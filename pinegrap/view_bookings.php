<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The staff agenda of appointment bookings: a day, a week or a month's list
 * of bookings, narrowed to a staff member, a room or device and to statuses,
 * with a period navigator. The day and week views draw a column per day; the list view
 * prints the month's bookings on the list table driver, which sorts and
 * searches them in the browser. Roles 0-2 see every staff member; a role-3
 * staff member sees their own bookings (includes/fn/booking_agenda.php).
 *
 * Reading only: bookings are made and changed on edit_booking.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// functions.php does not load the list table driver; the list view is drawn
// with it (pg_list_table_printed() and its sort columns).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_notes.php');

$user = validate_user();

if (!pg_booking_ready()) {
    output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

$bookings_scope = pg_booking_agenda_user_scope($user);

if ($bookings_scope === false) {
    log_activity('access denied to bookings');
    output_error(lang('Access denied'), 403);
}

$bookings_staff = pg_booking_agenda_staff();
$bookings_view = pg_booking_agenda_view($_GET['view'] ?? null);
$bookings_period = pg_booking_agenda_period($bookings_view, $_GET['date'] ?? null, time(), pg_list_period_week_first_day(), date_default_timezone_get());
$bookings_staff_id = pg_booking_agenda_staff_filter($_GET['staff'] ?? '', $bookings_scope, array_keys($bookings_staff));
$bookings_statuses = pg_booking_agenda_status_filter($_GET['status'] ?? null);

// The rooms and devices: null where the screen names none, so its bookings
// are read as on a site without any.
$bookings_rooms = pg_booking_agenda_rooms($bookings_scope, $_GET['resource'] ?? '', $bookings_period['start'], $bookings_period['end'], $bookings_view !== 'list', $bookings_statuses);
$bookings_resource_id = $bookings_rooms['resources'] ? $bookings_rooms['chosen'] : null;

// The state every link of the screen carries. The chips are kept in the
// address only when they differ from the default choice.
$bookings_state = array(
    'view'   => $bookings_view,
    'date'   => ($bookings_period['date'] !== $bookings_period['today']) ? $bookings_period['date'] : '',
    'staff'  => ($bookings_scope === null) ? $bookings_staff_id : 0,
    'resource' => (int) $bookings_resource_id,
    'status' => ($bookings_statuses !== pg_booking_agenda_status_filter(null)) ? $bookings_statuses : array(),
);

$bookings_days = $bookings_period['days'];
$bookings_heading = pg_list_period_heading(pg_list_period_range_from_dates($bookings_days[0], $bookings_days[count($bookings_days) - 1]));

$bookings_step_labels = array(
    'day'  => array(lang('Previous day'), lang('Next day')),
    'week' => array(lang('Previous week'), lang('Next week')),
    'list' => array(lang('Previous month'), lang('Next month')),
);

$bookings_navigator = '
                    <div class="d-inline-flex align-items-center flex-wrap" role="group" aria-label="' . h(lang('Period')) . '">
                        <a class="pg-icon-button" href="' . h(pg_booking_agenda_link($bookings_state, array('date' => $bookings_period['previous']))) . '" title="' . h($bookings_step_labels[$bookings_view][0]) . '" aria-label="' . h($bookings_step_labels[$bookings_view][0]) . '"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                        <a class="btn btn-sm btn-text theme-secondary" href="' . h(pg_booking_agenda_link($bookings_state, array('date' => ''))) . '">' . h(lang('Today')) . '</a>
                        <a class="pg-icon-button" href="' . h(pg_booking_agenda_link($bookings_state, array('date' => $bookings_period['next']))) . '" title="' . h($bookings_step_labels[$bookings_view][1]) . '" aria-label="' . h($bookings_step_labels[$bookings_view][1]) . '"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                        <span class="small fg-secondary ms-2">' . h($bookings_heading) . '</span>
                    </div>';

$bookings_views = '';

foreach (array('day' => array(lang('Day'), 'bi-calendar-day'), 'week' => array(lang('Week'), 'bi-calendar-week'), 'list' => array(lang('List'), 'bi-list-ul')) as $bookings_key => $bookings_label) {
    $bookings_active = ($bookings_key === $bookings_view);
    $bookings_views .= '<a class="btn btn-text theme-secondary' . ($bookings_active ? ' active' : '') . '"' . ($bookings_active ? ' aria-current="page"' : '') . ' href="' . h(pg_booking_agenda_link($bookings_state, array('view' => $bookings_key))) . '"><i class="bi ' . $bookings_label[1] . ' me-1" aria-hidden="true"></i>' . h($bookings_label[0]) . '</a>';
}

$bookings_new_query = array_filter(array('staff_id' => max(0, $bookings_staff_id), 'date' => ($bookings_view === 'day') ? $bookings_period['date'] : ''));

// The booking form names "no staff member" with a 0 of its own.
if ($bookings_staff_id === PG_BOOKING_AGENDA_UNSTAFFED) {
    $bookings_new_query['staff_id'] = 0;
}

// The list view's sort: a heading click sorts in the browser and is kept
// the way every printed list keeps it.
$bookings_list_columns = pg_booking_agenda_list_columns();

if ($bookings_resource_id !== null) {
    $bookings_list_columns['resource'] = array('heading' => lang('Room or device'));
}

$bookings_sort_columns = pg_list_table_printed_sort_columns($bookings_list_columns);
$bookings_sort_default = array('sort' => 'time', 'order' => 'asc');
$bookings_search = '';
$bookings_list_state = array('sorts' => array());

if ($bookings_view === 'list') {
    $bookings_list_state = pg_list_state('view_bookings', $bookings_sort_columns, $bookings_sort_default);
    $bookings_search = pg_list_table_search_box('view_bookings');
}

$bookings_toolbar = pg_screen_toolbar(array(
    'primary' => array('label' => lang('New booking'), 'url' => 'edit_booking.php' . ($bookings_new_query ? '?' . http_build_query($bookings_new_query) : ''), 'icon' => 'bi-plus-lg'),
    'grow'    => $bookings_navigator,
    'search'  => $bookings_search,
    'view'    => '<div class="btn-group btn-group-sm" role="group" aria-label="' . h(lang('View')) . '">' . $bookings_views . '</div>',
));

// The filters: the staff member (for those who see more than their own)
// and the status chips. A change sends the form at once; the button is for
// a browser without scripts.
$bookings_staff_select = '';

if ($bookings_scope === null) {
    $bookings_options = '<option value="">' . h(lang('All staff')) . '</option>';

    foreach ($bookings_staff as $bookings_member) {
        $bookings_options .= '<option value="' . (int) $bookings_member['id'] . '"' . (($bookings_member['id'] === $bookings_staff_id) ? ' selected' : '') . '>' . h(pg_booking_agenda_staff_label($bookings_staff, $bookings_member['id'])) . '</option>';
    }

    if (($bookings_staff_id === PG_BOOKING_AGENDA_UNSTAFFED) || pg_booking_agenda_unstaffed_used()) {
        $bookings_options .= '<option value="' . PG_BOOKING_AGENDA_UNSTAFFED . '"' . (($bookings_staff_id === PG_BOOKING_AGENDA_UNSTAFFED) ? ' selected' : '') . '>' . h(lang('No staff member')) . '</option>';
    }

    $bookings_staff_select = '
                        <div class="col-12 md:col-4 xl:col-3">
                            <label for="bookings_staff" class="form-label small mb-1">' . h(lang('Staff')) . '</label>
                            <select class="form-control form-control-sm" id="bookings_staff" name="staff" data-pg-combobox>' . $bookings_options . '</select>' . pg_fields_script() . '
                        </div>';
}

// The room or device, for everyone who has one among their bookings.
if ($bookings_resource_id !== null) {
    $bookings_options = '<option value="">' . h(lang('All rooms and devices')) . '</option>';

    foreach ($bookings_rooms['options'] as $bookings_room_id => $bookings_room_label) {
        $bookings_options .= '<option value="' . (int) $bookings_room_id . '"' . (($bookings_room_id === $bookings_resource_id) ? ' selected' : '') . '>' . h($bookings_room_label) . '</option>';
    }

    $bookings_staff_select = str_replace('md:col-4 xl:col-3', 'md:col-6 xl:col-3', $bookings_staff_select) . '
                        <div class="col-12 ' . (($bookings_scope === null) ? 'md:col-6' : 'md:col-4') . ' xl:col-3">
                            <label for="bookings_resource" class="form-label small mb-1">' . h(lang('Room or device')) . '</label>
                            <select class="form-control form-control-sm" id="bookings_resource" name="resource" data-pg-combobox>' . $bookings_options . '</select>' . pg_fields_script() . '
                        </div>';
}

$bookings_chips = '';

foreach (pg_booking_agenda_status_badges() as $bookings_status => $bookings_badge) {
    $bookings_chip_id = 'bookings_status_' . $bookings_status;
    $bookings_chips .= '<label class="btn btn-sm btn-outline theme-secondary btn-check rounded-pill me-2 mb-2" for="' . $bookings_chip_id . '"><input type="checkbox" name="status[]" value="' . h($bookings_status) . '" id="' . $bookings_chip_id . '"' . (in_array($bookings_status, $bookings_statuses, true) ? ' checked' : '') . '>' . h($bookings_badge[0]) . '</label>';
}

$bookings_filters = '
            <form action="view_bookings.php" method="get" id="bookings_filter" class="disable_shortcut card mb-7">
                <div class="card-body">
                    <input type="hidden" name="view" value="' . h($bookings_view) . '">
                    ' . (($bookings_state['date'] !== '') ? '<input type="hidden" name="date" value="' . h($bookings_state['date']) . '">' : '') . '
                    <div class="row g-3 align-items-end">
                        ' . $bookings_staff_select . '
                        <div class="col-12 ' . ((($bookings_resource_id !== null) && ($bookings_scope === null)) ? 'xl:col-6' : 'md:col-8 xl:col-9') . '">
                            <fieldset>
                                <legend class="form-label small mb-1">' . h(lang('Status')) . '</legend>
                                ' . $bookings_chips . '
                                <noscript><button type="submit" class="pg-button pg-button-fill mb-2">' . h(lang('Filter')) . '</button></noscript>
                            </fieldset>
                        </div>
                    </div>
                </div>
            </form>
            <script>
                // The staff search box (it has no name) changes as the
                // operator types; only a pick sends the form.
                document.getElementById("bookings_filter").addEventListener("change", function (event) {
                    if (!event.target.closest(".pg-combobox-menu")) {
                        this.submit();
                    }
                });
            </script>';

if ($bookings_view === 'list') {

    // The month's bookings, printed whole: the list table driver sorts and
    // searches them in the browser (browser mode).
    $bookings_rows = array();

    foreach (pg_booking_agenda_rows_rooms(pg_booking_agenda_rows($bookings_period['start'], $bookings_period['end'], $bookings_staff_id, $bookings_statuses, false, $bookings_resource_id), $bookings_rooms['resources'], time()) as $bookings_row) {
        $bookings_list_row = pg_booking_agenda_list_row($bookings_row, $bookings_staff, pg_booking_deposit_badge($bookings_row));

        if ($bookings_resource_id !== null) {
            $bookings_list_row['cells']['resource'] = pg_list_cell(pg_booking_agenda_rooms_html($bookings_row, 'pg-cell-truncate'), 'align-middle', array('data-pg-sort-value' => (string) ($bookings_row['resources'] ?? '')));

            // The phone's card shows the first columns only.
            $bookings_list_row['cells']['service'] = pg_list_cell(h((string) $bookings_row['service_name']) . pg_list_cell_phone_line(pg_booking_agenda_rooms_html($bookings_row)), 'align-middle', array('data-pg-sort-value' => (string) $bookings_row['service_name']));
        }

        $bookings_rows[] = $bookings_list_row;
    }

    $bookings_list = pg_list_table_printed(array(
        'list'    => 'view_bookings',
        'records' => 'booking',
        'columns' => $bookings_list_columns,
        'levels'  => $bookings_list_state['sorts'],
        'rows'    => $bookings_rows,
    ));

    $bookings_body = '
            <div class="card mb-12">
                ' . pg_list_table_html($bookings_list['source'], $bookings_list['page'], lang('Bookings')) . '
            </div>';

} else {

    $bookings_by_day = pg_booking_agenda_by_day(
        pg_booking_agenda_rows_rooms(pg_booking_agenda_rows($bookings_period['start'], $bookings_period['end'], $bookings_staff_id, $bookings_statuses, true, $bookings_resource_id), $bookings_rooms['resources'], time()),
        $bookings_days,
        date_default_timezone_get());

    $bookings_notes = ($bookings_view === 'day') ? pg_booking_agenda_notes(array_column(array_merge(...array_values($bookings_by_day)), 'id')) : array();

    // Seven columns from xl up, one per day; below that the days stack, so
    // a phone reads the week top to bottom.
    $bookings_column = ($bookings_view === 'week') ? 'col-12 md:col-6 xl:col' : 'col-12';
    $bookings_body = '<div class="row g-3 mb-12' . (($bookings_view === 'week') ? ' pg-bookings-week' : '') . '" data-pg-records="booking" data-pg-records-view="bookings">';

    foreach ($bookings_by_day as $bookings_day => $bookings_list) {
        $bookings_today = ($bookings_day === $bookings_period['today']);
        $bookings_items = '';

        foreach ($bookings_list as $bookings_row) {
            $bookings_who = pg_booking_agenda_staff_label($bookings_staff, (int) $bookings_row['staff_id']);

            // The line may break in a narrow column, never between a time and
            // its AM or PM.
            $bookings_time = str_replace(array(' AM', ' PM'), array("\u{00A0}AM", "\u{00A0}PM"), pg_booking_agenda_range($bookings_row['piece_start'], $bookings_row['end_at']));
            $bookings_began = pg_booking_agenda_began($bookings_row);

            $bookings_items .= '
                        <li class="list-group-item">
                            <a class="d-block pg-link-body-emphasis text-decoration-none" href="edit_booking.php?id=' . (int) $bookings_row['id'] . '">
                                <span class="d-flex justify-content-between align-items-start gap-2">
                                    <span class="fw-semibold">' . h($bookings_time) . '</span>
                                    <span class="text-nowrap">' . pg_booking_agenda_badge($bookings_row['status']) . pg_booking_deposit_badge($bookings_row) . '</span>
                                </span>
                                ' . (($bookings_began !== '') ? '<span class="d-block small fg-secondary">' . h($bookings_began) . '</span>' : '') . '
                                <span class="d-block text-break">' . h($bookings_row['name']) . '</span>
                                <span class="d-block small fg-secondary text-break">' . h((string) $bookings_row['service_name']) . (($bookings_scope === null) && ($bookings_staff_id === 0) ? ' · ' . h($bookings_who) : '') . '</span>' . pg_booking_agenda_rooms_html($bookings_row) . pg_booking_agenda_notes_html($bookings_notes[(int) $bookings_row['id']] ?? '') . '
                            </a>
                        </li>';
        }

        if ($bookings_items === '') {
            $bookings_items = '<li class="list-group-item small fg-secondary">' . h(lang('No bookings')) . '</li>';
        }

        $bookings_body .= '
                <section class="' . $bookings_column . '" aria-labelledby="bookings_day_' . h($bookings_day) . '">
                    <div class="card h-100' . ($bookings_today ? ' border-primary' : '') . '">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0" id="bookings_day_' . h($bookings_day) . '"' . ($bookings_today ? ' aria-current="date"' : '') . '>' . h(pg_booking_agenda_weekday($bookings_day)) . ' <span class="fg-secondary fw-normal">' . h(prepare_form_data_for_output($bookings_day, 'date')) . '</span></h2>
                            <span class="badge badge-subtle theme-secondary" title="' . h(lang('Bookings')) . '">' . count($bookings_list) . '</span>
                        </div>
                        <ul class="list-group list-group-flush">' . $bookings_items . '</ul>
                    </div>
                </section>';
    }

    $bookings_body .= '</div>';

}

// The list named to the assistant: its days, the staff member and the room or
// device picked.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Bookings'), array(
    lang('Period') => $bookings_heading,
    lang('Staff')  => ($bookings_staff_id !== 0) ? pg_booking_agenda_staff_label($bookings_staff, max(0, $bookings_staff_id)) : '',
) + (($bookings_state['resource'] > 0) ? array(lang('Room or device') => $bookings_rooms['options'][$bookings_resource_id]) : array()));

echo
pg_page_shell(array(
        'title'               => lang('Bookings'),
        'extra classes'       => 'calendar pg-measure-list',
        'icon'                => 'calendar',
        'heading'             => lang('Bookings'),
        'heading_description' => lang(array('string' => 'The appointments booked with your staff, by day, week or as a list. Times are in the site\'s time zone ({var:1}).', 'vars' => array(h(date_default_timezone_get())))),
    )) . '
<main id="content" class="container-fluid">
    ' . $bookings_toolbar . '
    ' . pg_booking_agenda_zone_note(defined('USER_TIMEZONE') ? USER_TIMEZONE : '', date_default_timezone_get(), time()) . '
    ' . $bookings_filters . '
    ' . $bookings_body . '
</main>
' . (($bookings_view === 'list') ? pg_js_bundle_tags('assets/js/pg_list_table.min.js') : '') . '
' .
output_footer();
