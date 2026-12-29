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

$user = validate_user();
validate_calendars_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
// The id is the one the handlers below act on: POST on a submit, GET on
// the form.
$requested_calendar_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_calendar_id) ? (int) $requested_calendar_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM calendars WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// if user does not have access to edit calendar, output error
if (validate_calendar_access($id) == false) {
    log_activity(lang('access denied to edit calendar'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$liveform = new liveform('edit_calendar', $id);

// get number of calendar events in this calendar
$number_of_calendar_events = pg_calendar_event_count($id);

if ($number_of_calendar_events === null) {
    output_error('Query failed.');
}

if (!$_POST) {
    // get calendar data
    $query =
        "SELECT calendars.name, calendars.last_modified_timestamp, user.user_username
        FROM calendars
        LEFT JOIN user ON calendars.last_modified_user_id = user.user_id
        WHERE calendars.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // A name sent back by a refused save stays as it was typed.
    $typed = !$liveform->prefill();

    if (!$typed) {
        $liveform->assign_field_value('name', $row['name']);
    }
    
    $output_delete_note = '';

    // if there are no calendar events in this calendar, allow delete
    if ($number_of_calendar_events == 0) {
        $output_delete_button = '<button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1  btn-solid theme-danger " data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('calendar')))) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>';

    // else there is at least one calendar event in this calendar, so disable delete button
    } else {
        // An explanation, not a question: a confirm() here asked OK/Cancel
        // and neither did anything.
        $output_delete_button = '<button type="button" value="Delete" class="btn my-1 btn-solid theme-danger no-submit" disabled aria-describedby="calendar_delete_note"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>';
        $output_delete_note = '
                                    <div class="form-text text-center" id="calendar_delete_note">' . lang('Please delete or remove all calendar events from this calendar before deleting this calendar.') . '</div>';
    }

    $calendar_pages = pg_calendar_views_of(pg_calendar_view_pages(), array($id));

    // Summary rows of the status column: the events on the calendar, linked
    // to its view, the pages of the site that show it, then when and by whom
    // it was last saved.
    $output_status =
        pg_calendar_form_status_row(lang('Events'), '<a href="calendars.php?calendar_id=' . $id . '">' . pg_format_number($number_of_calendar_events, 0) . '</a>', false)
        . pg_calendar_form_status_row(lang('Appears on these pages'), pg_calendar_pages_html($calendar_pages)
            . ($calendar_pages ? '' : '<div class="form-text fw-normal">' . h(pg_calendar_pages_how()) . '</div>'), false)
        . pg_calendar_form_status_row(lang('Last Modified'), pg_record_saved_html($row['last_modified_timestamp'], $row['user_username']));

    echo 
    
    pg_page_shell(
        array(
            'title'=> lang(array('string'=>'Edit Calendar Properties') ),
            'extra classes'=>'calendar pg-measure-edit',
            'icon'=>'calendar',
            'heading'=> lang(array('string'=>'Edit Calendar Properties') ),
            'heading_description' => lang('Edit the properties for this calendar.'),
            'cancel'=>array('enable'=>'true','title'=>lang('Return to Calendars'),'url' => 'calendars.php?calendar_id=' . $id),
            'breadcrumb' => array(
                array('label' => lang('Calendars'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_calendars.php'),
                array('label' => lang('View Calendars'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/calendars.php?calendar_id=' . h($id)),
                array('label' => lang(array('string'=>'Edit Calendar Properties'))),
            ),
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                
                <form name="form" action="edit_calendar.php" method="post"' . pg_record_form_attributes('calendar', $id, $typed) . '>
                    ' . get_token_field() . '
                    ' . pg_form_opened_fields(array('name' => (string) $row['name']), array(), $liveform->get_field_value('opened_values')) . '
                    <input type="hidden" name="id" value="' . h($id) . '" />
                    ' . pg_calendar_form_layout(
                        pg_calendar_form_cards($liveform, $output_status),
                        '
                                        <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                                        ' . $output_delete_button,
                        $output_delete_note
                    ) . '
                </form>
            </div>
        </div>
    
</main>' .
        output_footer();
    
    $liveform->remove_form();

} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_calendar.php?id=' . $id);
    
    // if calendar was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // if there are no calendar events in this calendar, proceed with deleting calendar
        if ($number_of_calendar_events == 0) {
            // get calendar name for log
            $query = "SELECT name FROM calendars WHERE id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $calendar_name = $row['name'];
            
            // delete calendar with its user assignments and its place in the views
            pg_calendar_delete($id) or output_error('Query failed.');
            log_activity(lang(array('string'=>'{var:1} ({var:2}) was deleted','vars'=>array(lang('calendar'), $calendar_name) )), $_SESSION['sessionusername']);

            $liveform->remove_form();
            $deleted_notice = lang(array('string'=>'{var:1} was deleted successfully','vars'=>lang('Calendar') ));

            // A user-role account reaches the calendars only through the ones
            // assigned to it: after deleting its last one the calendar list
            // would answer "Access denied", so it goes to the welcome screen.
            if (validate_calendars_access($user, true)) {
                $liveform_view_calendars = new liveform('view_calendars');
                $liveform_view_calendars->add_notice($deleted_notice);

                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_calendars.php');
            } else {
                $liveform_welcome = new liveform('welcome');
                $liveform_welcome->add_notice($deleted_notice);

                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/welcome.php');
            }
            
            
        
        // else there is at least one calendar event in this calendar, so prepare error
        } else {
            $liveform->add_fields_to_session();
            
            $liveform->mark_error('', lang('Please delete or remove all calendar events from this calendar before deleting this calendar.'));
            
            // forward user to edit calendar screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_calendar.php?id=' . $id);
        }
        
    // else calendar was not selected for delete
    } else {
        // A name nobody changed here stays as it is stored now.
        $_REQUEST = pg_form_opened_post($_POST, array('name' => (string) db_value("SELECT name FROM calendars WHERE id = '" . $id . "'"))) + array_diff_key($_REQUEST, $_POST);
        $liveform->add_fields_to_session();

        pg_calendar_form_validate_name($liveform, $id);
        
        // if there is an error, forward user back to edit calendar screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_calendar.php?id=' . $id);
            exit();
        }
        
        // update calendar
        pg_calendar_save($id, (string) $liveform->get_field_value('name'), $user['id']) or output_error('Query failed.');

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was modified','vars'=>array(lang('calendar'), $liveform->get_field_value('name') ) )), $_SESSION['sessionusername']);
        
        $liveform->remove_form();
        $liveform_calendars = new liveform('calendars');
        $liveform_calendars->add_notice(lang(array('string'=>'{var:1} was edited successfully','vars'=>lang('Calendar') )));
        
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php?calendar_id=' . $id);
        
        
    }
}