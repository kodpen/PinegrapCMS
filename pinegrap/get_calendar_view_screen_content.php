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

function get_calendar_view_screen_content($properties) {

    // A calendar view page draws nothing while Calendars is switched off
    // (Site Settings > Features), like the calendar system widget.
    if (pg_sw_feature_off('calendar_view') !== '') {
        return '';
    }

    $current_page_id = $properties['current_page_id'];
    $default_view = $properties['default_view'];
    $number_of_upcoming_events = $properties['number_of_upcoming_events'];
    $calendar_event_view_page_id = $properties['calendar_event_view_page_id'];
    // The calendar widget names the calendars it shows (id and name of each).
    $calendars = $properties['calendars'] ?? null;
    $device_type = $properties['device_type'];
    
    // remember the current URL to this calendar view, in case we need to forward user to it in the future
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');
    $back_script = pg_sw_keep_calendar_address(pg_page_cache_forms_on() && pg_page_cache_event_page_finds_back($calendar_event_view_page_id));
    
    // The calendar, view and date are kept in the session for the next visit.
    // A value sent as an array (?date[]=x) counts as not given and leaves the
    // kept one alone, and so does a view the calendar does not draw (?view=x):
    // stuck in the session, either wrote PHP warnings on every later visit
    // (the view also left the calendar empty). "?date" with no value (the
    // This Month link) still clears the date. Which view is drawn:
    // pg_calendar_view_kind(). The page's own view is not kept: a visitor who
    // chose nothing is nobody in particular to the page cache.
    if (isset($_GET['calendar_id']) && is_string($_GET['calendar_id'])) {
        $_SESSION['software']['calendar_views'][$current_page_id]['calendar_id'] = $_GET['calendar_id'];
    }

    $kept_view = $_SESSION['software']['calendar_views'][$current_page_id]['view'] ?? null;
    $view = pg_calendar_view_kind($default_view, $_GET['view'] ?? null, $kept_view, $device_type);

    if (isset($_GET['view']) || ($kept_view !== null)) {
        $_SESSION['software']['calendar_views'][$current_page_id]['view'] = $view;
    }

    if (isset($_GET['date']) && is_string($_GET['date'])) {
        $_SESSION['software']['calendar_views'][$current_page_id]['date'] = $_GET['date'];
    }

    if ($calendars === null) {
        // get all calendars for calendar pick list
        $query =
            "SELECT
               id,
               name
            FROM calendars
            ORDER BY name";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        $calendars = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $calendars[] = $row;
        }

        // loop through all calendars in order to prepare calendar pick list
        foreach ($calendars as $key => $calendar) {
            // check if calendar should be included in this calendar view
            $query =
                "SELECT calendar_id
                FROM calendar_views_calendars_xref
                WHERE
                    (calendar_id = ?)
                    AND (page_id = ?)";
            $result = db_q($query, array((string) $calendar['id'], (string) $current_page_id)) or output_error('Query failed.');

            // if calendar is not included in this view, then remove calendar from array
            if (mysqli_num_rows($result) == 0) {
                unset($calendars[$key]);
            }
        }
    }

    $link = '';
    
    if ($calendar_event_view_page_id) {
        $link = PATH . encode_url_path(get_page_name($calendar_event_view_page_id));
    }
    $output_calendar_views_date = '';
    if(isset($_SESSION['software']['calendar_views'][$current_page_id]['date'])){
        $output_calendar_views_date = $_SESSION['software']['calendar_views'][$current_page_id]['date'];
    }
    $output_calendar_views_calendar_id = '';
    if(isset($_SESSION['software']['calendar_views'][$current_page_id]['calendar_id'])){
        $output_calendar_views_calendar_id = $_SESSION['software']['calendar_views'][$current_page_id]['calendar_id'];
    }


    return get_calendar($output_calendar_views_calendar_id, $calendars, $view, 'published', '', $output_calendar_views_date, $link, $number_of_upcoming_events) . $back_script;
}