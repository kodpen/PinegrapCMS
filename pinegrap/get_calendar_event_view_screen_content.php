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

function get_calendar_event_view_screen_content($properties)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');

    global $user;

    // A calendar event view page draws nothing while Calendars is switched
    // off (Site Settings > Features), like the calendar event system widget.
    if (pg_sw_feature_off('calendar_event_view') !== '') {
        return '';
    }

    $current_page_id = $properties['current_page_id'];
    $notes = $properties['notes'];
    $back_button_label = $properties['back_button_label'];
    $editable = $properties['editable'];
    $calendar_event_id = $properties['calendar_event_id'];

    // If a calendar event id was not passed to this function by a process like
    // update search index, then this page is being called via a web browser,
    // so set the calendar event id to the value from the query string.
    if ($calendar_event_id == '') {
        $calendar_event_id = (isset($_GET['id']) && is_string($_GET['id'])) ? $_GET['id'] : '';
    }

    // A recurrence number is a whole number. An event opened without one is its
    // first occurrence. Anything else (text, an array from recurrence_number[]=)
    // would reach the date arithmetic in get_calendar_event() and stop the page.
    $recurrence_number = '';

    if (
        isset($_REQUEST['recurrence_number'])
        && is_string($_REQUEST['recurrence_number'])
        && ($_REQUEST['recurrence_number'] !== '')
    ) {
        $recurrence_number = (string) max(0, (int) $_REQUEST['recurrence_number']);
    }
    
    include_once('liveform.class.php');
    $liveform = new liveform('reserve_calendar_event', $calendar_event_id);
    
    // if the user did not come from the control panel, then prepare to output calendar event
    if ((isset($_GET['from']) == false) || (($_GET['from'] ?? '') != 'control_panel')) {
        // get calendar event data
        $calendar_event = get_calendar_event($calendar_event_id, $recurrence_number);
        
        // if calendar event could not be found, then output error
        if ($calendar_event == FALSE) {
            output_error(lang('The requested calendar event could not be found. <a href="javascript:history.go(-1)">Go back</a>.'));
        }
        
        // if calendar event is not published, output error
        if ($calendar_event['published'] == 0) {
            output_error(lang('The requested calendar event is not currently published. <a href="javascript:history.go(-1)">Go back</a>.'));
        }

        // A repeat past the last one, or a date removed from the calendar,
        // does not take place: the page does not draw it.
        if (!pg_calendar_event_occurrence_takes_place($calendar_event, $recurrence_number)) {
            output_error(lang('The requested calendar event could not be found. <a href="javascript:history.go(-1)">Go back</a>.'));
        }
        
        // get all calendars that belong to this event
        $query =
            "SELECT
                calendar_id
            FROM calendar_events_calendars_xref
            WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $calendar_event_id)) or output_error('Query failed.');
        
        $calendar_ids = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $calendar_ids[] = $row['calendar_id'];
        }

        // Is the event in a calendar this calendar event view page shows? An
        // event in no calendar is allowed on no such page: there is no query
        // then (an empty list would build "WHERE  AND", which fails).
        $calendar_condition = pg_calendar_event_view_calendar_condition($calendar_ids);
        $allowed_in_view = false;

        if ($calendar_condition !== null) {
            $query =
                "SELECT calendar_id
                FROM calendar_event_views_calendars_xref
                WHERE
                    " . $calendar_condition[0] . "
                    AND (page_id = ?)";
            $result = db_q($query, array_merge($calendar_condition[1], array((string) $current_page_id))) or output_error('Query failed.');
            $allowed_in_view = (mysqli_num_rows($result) > 0);
        }

        // if calendar event is not allowed in this view, then output error
        if (!$allowed_in_view) {
            output_error(lang('The requested calendar event is not allowed in this calendar event view. <a href="javascript:history.go(-1)">Go back</a>.'));
        }
        
        $output_location = '';
        
        // if locations are not blank, then output them to the page
        if ($calendar_event['location'] != '') {
            $output_location = lang('Location(s)') . ': ' . h(pg_tr_data_text((string) $calendar_event['location'])) . '<br />';
        }
        
        $output_recurrence_number = '';
        
        // if there is a recurrence number, then output it
        if ($recurrence_number != '') {
            $output_recurrence_number = '&recurrence_number=' . h($recurrence_number);
        }
        
        // if edit mode is on and if the user has access to edit this calendar event, then output edit button for images
        if (
            ($editable == TRUE) 
            && (
                ($user['role'] < 3) 
                || (
                    ($user['manage_calendars'] == TRUE) 
                    && (validate_calendar_event_access($calendar_event['id']) == TRUE)
                )
            )
        ) {
            // add the edit container to images in content
            $calendar_event['full_description'] = add_edit_button_for_images('calendar_event', $calendar_event['id'], $calendar_event['full_description']);
        }
        
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
        $calendar_event['full_description'] = pg_rich_text_fit($calendar_event['full_description']);
        $calendar_event['notes_content'] = pg_rich_text_fit($calendar_event['notes_content']);

        $output_notes = '';
        
        // if notes are enabled for this calendar event view and the notes for this calendar event are not blank, then prepare to output notes
        if (($notes == 1) && ($calendar_event['notes_content'] != '')) {
            $output_notes = 
                '<fieldset class="software_fieldset" style="margin-bottom: 15px; clear: both;">
                    <legend class="software_legend">' . lang('Notes') . '</legend>
                    <div style="margin: 10px">
                        ' . $calendar_event['notes_content'] . '
                    </div>
                </fieldset>';
        }
        
        $output_no_remaining_spots_message = '';
        $output_reserve_button = '';
        $output_reserve_form = '';
        
        // if reservations is enabled and reservation product still exists and is enabled
        // and the shop that sells it is on and the event is not in the past,
        // then prepare reservation info.
        if (
            ($calendar_event['reservations'] == 1)
            && ($calendar_event['product_id'] != '')
            && ($calendar_event['product_enabled'] == 1)
            && !pg_shop_off()
            && (strtotime($calendar_event['end_date_and_time']) >= time())
        ) {
            // A date whose sale closed before its start is closed, never full.
            if (!empty($calendar_event['sale_closed'])) {
                $output_no_remaining_spots_message = '<p>' . h(pg_event_sale_closed_text()) . '</p>';

            // if reservations are not limited
            // or enough spots are left for one ticket
            // and inventory is disabled for product
            // or the inventory quantity is greater than 0
            // or the product is allowed to be backordered
            // then output reserve form
            } elseif (($kinds_form = pg_event_ticket_form($calendar_event, $recurrence_number, (int) $current_page_id, get_request_uri(), true)) !== '') {
                // Several kinds of ticket: the form lists them, also on a full date.
                $output_reserve_form = $kinds_form;

                if (pg_event_date_full($calendar_event)) {
                    $output_no_remaining_spots_message = $calendar_event['no_remaining_spots_message'];
                }

            } elseif (
                !pg_event_date_full($calendar_event)
                &&
                (
                    ($calendar_event['inventory'] == 0)
                    || ($calendar_event['inventory_quantity'] > 0)
                    || ($calendar_event['backorder'] == 1)
                )
            ) {
                $output_reserve_form =
                    '<form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/reserve_calendar_event.php" method="post" style="margin: 0em; display: inline"' . pg_form_values_mark('cart') . '>
                        ' . get_token_field() . '
                        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$current_page_id)) . '
                        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'calendar_event_id', 'value'=>$calendar_event['id'])) . '
                        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'recurrence_number', 'value'=>$recurrence_number)) . '
                        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'require_cookies', 'value'=>'true')) . '
                        <input type="submit" name="submit" value="' . h($calendar_event['reserve_button_label']) . '" class="software_input_submit_primary submit_button" />
                    </form>';
            
            // else reservation is not available, so output message(s)
            } else {
                // if no spot is left for a ticket, then output no remaining spots message
                if (pg_event_date_full($calendar_event)) {
                    $output_no_remaining_spots_message = $calendar_event['no_remaining_spots_message']
                        . pg_stock_notify_event_line($calendar_event, (int) $recurrence_number, (int) $current_page_id, get_request_uri());
                }
                
                // if inventory is enabled for product and the inventory quantity is 0 and product is not allowed to be backordered, then output out of stock message
                if (
                    ($calendar_event['inventory'] == 1)
                    && ($calendar_event['inventory_quantity'] == 0)
                    && ($calendar_event['backorder'] == 0)
                ) {
                    // if the message is not blank, then add a space for separation
                    if ($output_no_remaining_spots_message != '') {
                        $output_no_remaining_spots_message .= ' ';
                    }
                    
                    $output_no_remaining_spots_message .= $calendar_event['out_of_stock_message'];
                }
            }
        }
        
        $output_back_button = '';
        
        // The back button returns to the calendar the visitor came from. A visitor who
        // opened the event directly (a shared link, a search result) has none, and an
        // empty link would only reload this page, so the button is left out.
        $last_calendar_view_url = $_SESSION['software']['last_calendar_view_url'] ?? '';

        // A kept page has the button too, hidden, and its script finds the
        // way back in the browser (includes/fn/page_cache_event.php).
        $back_kept = pg_page_cache_event_shown($calendar_event, (int) $recurrence_number);

        if (!$back_kept) {
            pg_page_cache_personal('calendar_back');
        }

        // if back button label is not blank, then prepare to output back button
        if (($back_button_label != '') && (($last_calendar_view_url != '') || $back_kept)) {
            // if there is a reserve form, then add separation and set class
            if ($output_reserve_form != '') {
                $output_back_button .= '&nbsp;&nbsp;';
                $output_class = 'software_button_secondary';
                
            // else there is no reserve form, so set class
            } else {
                $output_class = 'software_button_primary';
            }
            
            $output_back_button .= '<a href="' . h($last_calendar_view_url) . '" class="' . $output_class . '"' . ($back_kept ? ' data-pg-calendar-back="link"' : '') . '>' . h($back_button_label) . '</a>';

            if ($back_kept) {
                if ($last_calendar_view_url == '') {
                    $output_back_button = pg_event_back_taken($output_back_button);
                }

                $output_back_button .= pg_event_back_script();
            }
        }
        
        $output_reserve_form_and_or_back_button = '';
        
        // if there is a reserve form or back button, then output area for both
        if (($output_reserve_form != '') || ($output_back_button != '')) {
            $output_reserve_form_and_or_back_button = '<div style="margin-top: 1em; margin-bottom: 1.5em">' . $output_reserve_form . $output_back_button . '</div>';
        }
        
        $output =
            $liveform->output_errors() . '
            ' . $liveform->output_notices() . '
            <div style="margin-bottom: 10px" class="software_calendar_event"><h2>' . h($calendar_event['name']) . '</h2></div>
            <div class="heading" style="border:none;">
                ' . $calendar_event['date_and_time_range'] . '<br />
                ' . $output_location . '
            </div>
            <div class="software_icalendar_link"><a class="software_button_tiny_secondary" style="font-weight: normal;" href="' . URL_SCHEME . HOSTNAME . OUTPUT_PATH . h(encode_url_path(get_page_name($current_page_id))) . '?id=' . h($calendar_event_id) . $output_recurrence_number . '&icalendar=true">' . lang('Add Event to my Personal Calendar') . '</a></div>
            <div class="data" style="margin-top: 10px; margin-bottom: 15px">
                ' . $calendar_event['full_description'] . '
            </div>
            ' . $output_notes . '
            ' . $output_no_remaining_spots_message . '
            ' . $output_reserve_form_and_or_back_button;
        
        $liveform->remove_form();

        return $output;
    
    // else the user did come from the control panel, so prepare to output filler
    } else {
        return '<p class="software_notice">' . lang('Calendar Event details will be displayed here when this page is linked to from a Calendar Page Type.') . '</p>';
    }
}
?>