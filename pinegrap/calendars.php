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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close_html.php');

$user = validate_user();
validate_calendars_access($user);

$liveform = new liveform('calendars');

// The calendar, view, status and date are kept in the session for the next
// visit. A value sent as an array (?date[]=x) counts as not given, and a view
// the calendar does not draw (?view=x) falls back to the monthly one: either
// stuck in the session, and every later visit wrote PHP warnings.
if (isset($_GET['calendar_id']) && is_string($_GET['calendar_id'])) {
    $_SESSION['software']['calendars']['calendar_id'] = $_GET['calendar_id'];
}

if (isset($_GET['view']) && is_string($_GET['view'])) {
    $_SESSION['software']['calendars']['view'] = $_GET['view'];
}

if (!in_array(($_SESSION['software']['calendars']['view'] ?? ''), array('', 'monthly', 'weekly'), true)) {
    $_SESSION['software']['calendars']['view'] = '';
}

if (isset($_GET['status']) && is_string($_GET['status'])) {
    $_SESSION['software']['calendars']['status'] = $_GET['status'];
}

if (isset($_GET['date']) && is_string($_GET['date'])) {
    $_SESSION['software']['calendars']['date'] = $_GET['date'];
}

// get all calendars for calendar pick list
$query =
    "SELECT
       id,
       name
    FROM calendars
    ORDER BY name";
$result = mysqli_query(db::$con, $query) or output_error('Query failed.');

$calendars = array();
$calendar_name = '';

// loop through all calendars in order to prepare calendar pick list
while ($row = mysqli_fetch_assoc($result)) {
    // if user has access to calendar, then include this calendar
    if (validate_calendar_access($row['id']) == true) {
        $calendars[] = $row;
        
        // Get current calendar name
        if ($row['id'] == ($_SESSION['software']['calendars']['calendar_id'] ?? '')) {
            $calendar_name = $row['name'];
        }
    }
}
$output_edit_calendar_button = array();
$create_calendar_event_url = 'add_calendar_event.php';
$pg_breadcrumb_items = array(
    array('label' => lang('Calendars'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_calendars.php'),
);
if($calendar_name == ''){
    $calendar_name = lang('All Calendars');
    $pg_breadcrumb_items[] = array('label' => lang('All Calendars'));
}else{
    $pg_breadcrumb_items[] = array('label' => $calendar_name);
    // The create screen starts with the viewed calendar ticked.
    $create_calendar_event_url = 'add_calendar_event.php?calendar_id=' . urlencode((string) $_SESSION['software']['calendars']['calendar_id']);
    $output_edit_calendar_button = array('label' => lang('Edit Calendar Properties'), 'url' => 'edit_calendar.php?id=' . urlencode((string) ($_SESSION['software']['calendars']['calendar_id'] ?? '')), 'icon' => 'bi-pencil');
}

// An event is posted to a calendar, so with none the calendar comes first:
// the event form could not be saved.
$output_primary_button = array('label' => lang('Create Calendar Event'), 'url' => $create_calendar_event_url, 'icon' => 'bi-plus-circle');
$output_no_calendar = '';

if (!$calendars) {
    $may_add_calendar = ($user['role'] < 3);
    $output_primary_button = $may_add_calendar ? array('label' => lang('Create Calendar'), 'url' => 'add_calendar.php', 'icon' => 'bi-plus-circle') : array();
    $output_no_calendar = pg_empty_state(
        'bi-calendar3',
        lang('No calendar yet'),
        $may_add_calendar
            ? lang('An event is posted to a calendar, so create the calendar first.')
            : lang('An event is posted to a calendar. Ask a manager to open one to you.'));
}

echo


pg_page_shell(
    array(
        'title'=> lang('View Calendars'),
        'extra classes'=>'calendar pg-measure-list',
        'icon'=>'calendar', 
        'heading'=> lang('View Calendars'),
        'heading_description' => lang('View and update this calendar.'),
        'cancel'=>array(
            'enable'=>'true',
            'title'=>lang('Return to Calendars'),
            'url'=>'view_calendars.php'
        ),
        'breadcrumb' => $pg_breadcrumb_items,
    )
) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'primary'   => $output_primary_button,
        'secondary' => $output_edit_calendar_button,
    )) . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . pg_calendar_day_close_notes_html($user) . '
            <div class="card my-7" data-pg-records="calendar_event calendar" data-pg-records-view="calendar_' . md5(json_encode($_SESSION['software']['calendars'] ?? null)) . '">
                ' . (!$calendars ? $output_no_calendar : get_calendar(($_SESSION['software']['calendars']['calendar_id'] ?? ''), $calendars, ($_SESSION['software']['calendars']['view'] ?? ''), ($_SESSION['software']['calendars']['status'] ?? ''), $user, ($_SESSION['software']['calendars']['date'] ?? ''), PATH . SOFTWARE_DIRECTORY . '/edit_calendar_event.php')) . '
            </div>
        </div>
    </div>
</main>
' . ($calendars ? pg_calendar_day_close_dialog_html(($calendar_name !== lang('All Calendars')) ? (int) $_SESSION['software']['calendars']['calendar_id'] : 0) : '') . '
' . output_footer();

$liveform->remove_form();