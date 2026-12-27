<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visitors by kind (Calendars): a month of visits, all events or one, and a
 * row a kind of ticket with the pieces sold, those refunded and the people
 * checked in; the same by event and kind as CSV
 * (includes/fn/event_visitors.php). Only the events of the calendars this
 * person may manage are counted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_visitors.php');

$user = validate_user();
validate_calendars_access($user);

$month = pg_event_visitors_month($_GET['month'] ?? null, date('Y-m-d'));
$event_id = (is_string($_GET['event'] ?? null) && ctype_digit($_GET['event']) && (strlen($_GET['event']) < 11)) ? (int) $_GET['event'] : 0;
$report = pg_event_visitors_read($month, $user, $event_id);
$heads = array(lang('Kind of ticket'), lang('Pieces sold'), lang('Refunded'), lang('People checked in'));
$kind_name = function ($name) {
    return ($name !== '') ? $name : lang('A product that was deleted');
};

// ------------------------------------------------------------------ export
if (($_GET['export'] ?? '') === 'csv') {
    header('Cache-Control: private, no-store');
    pg_csv_download_start('visitors_' . $month['value'] . '.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, array_merge(array(lang('Event')), $heads), ',', '"', pg_csv_escape_char());

    foreach ($report['lines'] as $line) {
        fputcsv($out, pg_event_visitors_csv_row(array('kind' => $kind_name($line['kind'])) + $line), ',', '"', pg_csv_escape_char());
    }

    fclose($out);
    exit();
}

// ------------------------------------------------------------------ display
$rows = '';

foreach ($report['kinds'] as $kind) {
    $rows .= '<tr><th scope="row" class="fw-normal text-break">' . h($kind_name($kind['name'])) . '</th>';

    foreach (array('sold', 'refunded', 'people') as $figure) {
        $rows .= '<td class="text-end pg-tabular">' . pg_format_number($kind[$figure], 0) . '</td>';
    }

    $rows .= '</tr>';
}

$total = $report['total'];
$table = ($rows === '')
    ? '<p class="text-center fg-secondary py-7 px-5 mb-0">' . h(lang('No ticket was sold for a visit in this month.')) . '</p>'
    : '<table class="pg-report-table"><thead><tr><th>' . h($heads[0]) . '</th><th class="text-end">' . h($heads[1]) . '</th><th class="text-end">' . h($heads[2]) . '</th><th class="text-end">' . h($heads[3]) . '</th></tr></thead>
        <tbody>' . $rows . '<tr class="pg-report-total"><th scope="row">' . h(lang('Total')) . '</th><td class="text-end pg-tabular">' . pg_format_number($total['sold'], 0) . '</td><td class="text-end pg-tabular">' . pg_format_number($total['refunded'], 0) . '</td><td class="text-end pg-tabular">' . pg_format_number($total['people'], 0) . '</td></tr></tbody></table>';

$options = '<option value="">' . h(lang('All events')) . '</option>';

foreach ($report['events'] as $id => $name) {
    $options .= '<option value="' . (int) $id . '"' . (((int) $id === $event_id) ? ' selected' : '') . '>' . h($name) . '</option>';
}

$months = '';

foreach (pg_event_visitors_months($month['value'], date('Y-m-d')) as $value) {
    $months .= '<option value="' . $value . '"' . (($value === $month['value']) ? ' selected' : '') . '>' . h(get_month_name_from_number(substr($value, 5, 2)) . ' ' . substr($value, 0, 4)) . '</option>';
}

echo pg_page_shell(array(
    'title' => lang('Visitors by kind'),
    'extra classes' => 'calendar pg-measure-report',
    'icon' => 'calendar',
    'heading' => lang('Visitors by kind'),
    'heading_description' => h(lang('How many tickets of each kind were sold for a month\'s visits, and how many people came.')),
    'cancel' => false,
    'help' => 'calendars',
)) . '
<main id="content" class="container-fluid">
    <form method="get" action="event_visitors.php" class="pg-report-tools">
        <span class="pg-report-field"><label class="pg-report-label" for="month">' . h(lang('Month of the visit')) . '</label><select class="pg-input" id="month" name="month">' . $months . '</select></span>
        <span class="pg-report-field"><label class="pg-report-label" for="event">' . h(lang('Event')) . '</label><select class="pg-input" id="event" name="event">' . $options . '</select></span>
        <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Show')) . '</button>
        <a class="pg-button pg-button-quiet ms-auto" href="event_visitors.php?' . h(http_build_query(array('month' => $month['value'], 'event' => ($event_id > 0) ? $event_id : '', 'export' => 'csv'))) . '"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . h(lang('Export')) . '</a>
    </form>
    <div class="mb-5">' . pg_report_figures_html(array(
        pg_report_view_figure($heads[1], pg_format_number($total['sold'], 0), 'bi-ticket-perforated', 'blue'),
        pg_report_view_figure($heads[2], pg_format_number($total['refunded'], 0), 'bi-arrow-counterclockwise', 'rose'),
        pg_report_view_figure($heads[3], pg_format_number($total['people'], 0), 'bi-people', 'teal'),
    )) . '</div>
    <section class="pg-card pg-report-frame">
        <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . h($heads[0]) . '</h3><span class="pg-report-frame-note">' . h(get_month_name_from_number(substr($month['value'], 5, 2)) . ' ' . substr($month['value'], 0, 4)) . '</span></div>
        <div class="pg-report-frame-body table-responsive">' . $table . '</div>
    </section>
    <p class="small fg-secondary my-5">' . h(lang('A ticket counts in the month of its visit, whenever it was ordered. Refunded tickets are among those sold; tickets of cancelled orders are not counted.')) . ' '
        . h(lang('A family ticket is one piece and as many people as it admits. An event sold as a whole series counts its tickets in the month of its first date, and its visitors in the month they came.')) . '</p>
</main>
' . output_footer();
