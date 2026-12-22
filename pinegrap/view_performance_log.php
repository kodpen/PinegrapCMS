<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Performance monitor report — backend admin view of perf_log table populated
 * by the shutdown handler in functions.php (perf_monitor_shutdown).
 *
 * Staff only (administrator, manager, designer). Contributors are excluded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// Administrator, manager and designer. Contributors are excluded.
//
// 'manager' maps to role number 2 in validate_area_access(), so the check is
// role <= 2. The names in that function do not line up with the role table —
// its 'designer' case is number 1, which is Manager — so read the number, not
// the word.
//
// These screens were administrator-only, which was inconsistent: a manager can
// open Settings and already sees this same data summarised in the dashboard
// widgets, but was refused the screen that explains it.
validate_area_access($user, 'manager');

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_filters.php');
$liveform = new liveform('view_performance_log');

// ---- Filters ---------------------------------------------------------------
//
// Read before the reset, which lands back on the view it was sent from. One
// sent as an array (?range[]=x) counts as not given: it ended in an error page.

// The query counts arrive with the 2026.4.8 upgrade (8.15). Until then their
// columns are left out of the sort, the queries and the tables below.
$has_query_stats = pg_schema_has('perf_stats', 'total_queries') && pg_schema_has('perf_stats', 'max_queries');

$area_options = array(
    ''         => lang('All areas'),
    'backend'  => lang('Backend'),
    'frontend' => lang('Frontend'),
);

// Each sort key is the row key pg_perf_report() sorts by.
$slow_sort_keys = array('area', 'label', 'hits', 'avg_ms', 'max_ms', 'avg_kb', 'max_kb', 'avg_cpu');

if ($has_query_stats) {
    $slow_sort_keys[] = 'avg_queries';
    $slow_sort_keys[] = 'max_queries';
}

$sort_directions = array('asc' => 'asc', 'desc' => 'desc');

$filter_defaults = array(
    'range'     => '7',
    'area'      => '',
    'search'    => '',
    'slow_sort' => 'avg_ms',
    'slow_dir'  => 'desc',
    'mem_sort'  => 'max_kb',
    'mem_dir'   => 'desc',
);

$filters = pg_log_filters_checked($_GET, array(
    'range'     => pg_log_periods(),
    'area'      => $area_options,
    'slow_sort' => array_flip($slow_sort_keys),
    'slow_dir'  => $sort_directions,
    'mem_sort'  => array_flip(array('area', 'label', 'hits', 'max_kb', 'avg_kb', 'avg_ms')),
    'mem_dir'   => $sort_directions,
), $filter_defaults);

// Free-text search across request_url + script_name. Trim to drop accidental whitespace,
// cap length to keep query plans sane on a heavily indexed table. The cap counts
// characters, so a multi-byte letter is never cut in half (a broken byte sequence
// printed back as an empty box).
$filters['search'] = pg_log_search_term(isset($_GET['search']) ? $_GET['search'] : '', 200);

$range = $filters['range'];
$area = $filters['area'];
$search = $filters['search'];
$slow_sort = $filters['slow_sort'];
$slow_dir = $filters['slow_dir'];
$mem_sort = $filters['mem_sort'];
$mem_dir = $filters['mem_dir'];
$list_url = pg_log_filters_url('view_performance_log.php', $filters, $filter_defaults);

// ---- Reset (clear all log data) -------------------------------------------
// TRUNCATE on the perf_log table, allowed by the activity log's rule for
// deleting logs (pg_log_clear_allowed()). Goes through the standard
// CSRF-token + POST pattern so a stray GET URL can't wipe diagnostics.
// We TRUNCATE rather than DELETE because the table has no foreign-key
// dependencies and TRUNCATE resets AUTO_INCREMENT in one step.
// perf_stats arrives with an upgrade; the reset and the screen both ask here.
$table_exists = pg_schema_has('perf_stats');

$can_clear = pg_log_clear_allowed(MASS_DELETION, defined('USER_ROLE') ? USER_ROLE : null);

if (isset($_POST['submit_clear'])) {
    validate_token_field();
    if (!$can_clear) {
        log_activity(lang('access denied because user attempted to access area for higher role'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }
    if ($table_exists) {
        mysqli_query(db::$con, "TRUNCATE perf_stats") or output_error('Query failed.');
        mysqli_query(db::$con, "TRUNCATE perf_log") or output_error('Query failed.');
        log_activity(lang('cleared all performance log data'), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('Performance log data has been cleared.'));
    }
    // The clear form posts to the filtered address, so the user lands back on
    // the same view, just empty. go() needs the absolute path.
    go(PATH . SOFTWARE_DIRECTORY . '/' . $list_url);
}

// ---- Conditions ------------------------------------------------------------

$start_timestamp = time() - (int) $range * 86400;

$where = "WHERE log_timestamp >= " . (int) $start_timestamp;
if ($area !== '') {
    $where .= " AND area = '" . escape($area) . "'";
}
if ($search !== '') {
    // escape_like protects against % and _ being interpreted as wildcards by user input.
    $like = '%' . escape_like($search) . '%';
    $where .= " AND (request_url LIKE '" . escape($like) . "' OR script_name LIKE '" . escape($like) . "')";
}

// ---- Detect missing table (migration not yet run) --------------------------

// Reached directly by URL while monitoring is off: the tables were emptied
// when it was switched off, so the screen would show an empty report with no
// explanation. Say why, and offer the way back.
if (defined('PERF_MONITOR_ENABLED') && !PERF_MONITOR_ENABLED) {
    echo pg_page_shell(array(
        'title'         => lang('Performance Log'),
        'extra classes' => 'setting',
        'icon'          => 'setting',
        'heading'       => lang('Performance Log'),
        'heading_description' => h(lang('Per-request runtime metrics recorded after each response is flushed to the client.')),
    ));

    echo '<main id="content" class="container-fluid">
        <div class="alert theme-secondary d-flex align-items-center my-7">
            <i class="bi bi-speedometer2 me-3"></i>
            <div>' . lang('Performance monitoring is turned off, and the records were cleared when it was switched off.')
            . ' <a href="' . pg_settings_link('features', 'pgset-features') . '">' . lang('Site Settings') . '</a></div>
        </div>
    </main>';

    echo output_footer();
    exit;
}

if (!$table_exists) {
    echo pg_page_shell(array(
        'title' => lang('Performance Log'),
        'extra classes' => 'setting',
        'icon' => 'setting',
        'heading' => lang('Performance Log'),
        'heading_description' => h(lang('Per-request runtime metrics recorded after each response is flushed to the client.')),
    ));
    echo '<main id="content" class="container-fluid">
        <div class="alert theme-warning my-7">
            <i class="bi bi-exclamation-triangle me-3"></i>'
            . lang('The performance tables do not exist yet. Please run the software upgrade to create them.')
        . '</div>
    </main>';
    echo output_footer();
    exit;
}

// The slow requests' own query count came with the same upgrade.
$has_query_log = pg_schema_has('perf_log', 'query_count');

// ---- Summary KPIs ----------------------------------------------------------
//
// Read from the hourly summary, not from raw rows. This is the change that
// took the report from forty seconds to instant: perf_stats holds one row per
// page per hour instead of one row per request, so the same window is a few
// hundred rows rather than a million and a half.

$stats_where = "WHERE hour_start >= " . (int) $start_timestamp;

if ($area !== '') {
    $stats_where .= " AND area = '" . escape($area) . "'";
}

if ($search !== '') {
    $like = '%' . escape_like($search) . '%';
    $stats_where .= " AND label LIKE '" . escape($like) . "'";
}

// One grouped read for the period: a row per page and area with the sums of
// its hourly buckets; pg_perf_report() makes the summary and both page tables
// from it. Grouping three times, twice sorted by an aggregate, cost most of
// the screen's time on a large perf_stats. The rows stream unbuffered.
//
// Over 7 and 30 days the buckets are folded by their key first: up to three
// times faster on a large table. A day holds too few buckets a page to win
// back the second grouping.
$groups_query = pg_perf_report_sql($stats_where, $range !== '1', $has_query_stats);

$groups_result = mysqli_query(db::$con, $groups_query, MYSQLI_USE_RESULT);

// Each table is ordered by its sort, then by its own default key, then by
// page and area, so the 25 rows kept never change between two loads.
$report = pg_perf_report_read($groups_result, function () {
    return mysqli_errno(db::$con);
}, $slow_sort, $slow_dir, $mem_sort, $mem_dir, 25);

if ($groups_result) {
    mysqli_free_result($groups_result);
}

// A slow server can end the read before its last row. The cards and tables
// then show a dash under a notice: a zero or a part of the sums would read as
// the period's.
$unread = ($report === null);

if ($unread) {
    $report = pg_perf_report(array(), $slow_sort, $slow_dir, $mem_sort, $mem_dir, 25);
}

$summary = $report['summary'];
$total = (int) $summary['total'];

// The percentile is gone on purpose. Computing it needs every individual
// duration, which is exactly the million rows this change stops keeping — and
// the old query walked 1.5 million of them every time this page was opened,
// making the report the slowest thing on the site.
//
// The slow-request count replaces it and is more useful: a percentile tells
// you a number moved, this tells you how many requests crossed the line and
// lets you click through to each one.
$slow_total = (int) $summary['slow_total'];

// ---- Recent slowest individual requests -----------------------------------

$recent_slow_query =
    // perf_log now holds ONLY requests that crossed the slow threshold, so
    // this is the outlier list by construction rather than by sorting a
    // million ordinary rows. The address, user agent and query string are what
    // turn "something took 101 seconds" into something answerable.
    "SELECT id, request_url, query_string, script_name, area, method, http_status,
            duration_ms, peak_memory_kb, cpu_user_ms, cpu_system_ms,
            ip_address, user_agent, user_id, log_timestamp" . ($has_query_log ? ", query_count" : "") . "
    FROM perf_log
    $where
    ORDER BY duration_ms DESC, id DESC
    LIMIT 50";

$recent_slow_result = mysqli_query(db::$con, $recent_slow_query);

// One notice for both reads, so it is worked out after the second.
$unread_notice = ($unread || !$recent_slow_result)
    ? '<div class="alert theme-warning" role="alert">' . lang('The database did not finish reading these records. Try again, or choose a shorter period.') . '</div>'
    : '';

// ---- Render helpers --------------------------------------------------------

function pmon_format_kb($kb) {
    $kb = (float) $kb;
    if ($kb >= 1024 * 1024) {
        return pg_format_number($kb / 1024 / 1024, 2) . ' GB';
    }
    if ($kb >= 1024) {
        return pg_format_number($kb / 1024, 1) . ' MB';
    }
    return pg_format_number($kb, 0) . ' KB';
}

function pmon_duration_class($ms) {
    if ($ms >= 2000) { return 'fg-danger fw-bold'; }
    if ($ms >= 500)  { return 'fg-warning fw-bold'; }
    return 'fg-success';
}

function pmon_area_badge($area) {
    if ($area === 'backend') {
        return '<span class="badge theme-primary">' . lang('Backend') . '</span>';
    }
    return '<span class="badge theme-success">' . lang('Frontend') . '</span>';
}

// Build a sortable column header. $filters and $filter_defaults make the link's address, so
// the filters and the OTHER table's sort are preserved across clicks. The link toggles
// asc/desc when clicking the active column; otherwise defaults to desc (most useful first).
function pmon_sort_header($key, $label, $sort_param, $dir_param, $filters, $filter_defaults, $extra_th_classes = '') {
    $current_dir = $filters[$dir_param];
    $is_active = ($key === $filters[$sort_param]);
    $next_dir = 'desc';
    $arrow = '<i class="bi bi-arrow-down-up fg-3 ms-1 small"></i>';
    // The caret alone shows the direction only to the eye.
    $aria_sort = '';
    if ($is_active) {
        if ($current_dir === 'asc') {
            $next_dir = 'desc';
            $arrow = '<i class="bi bi-caret-up-fill ms-1 small"></i>';
            $aria_sort = ' aria-sort="ascending"';
        } else {
            $next_dir = 'asc';
            $arrow = '<i class="bi bi-caret-down-fill ms-1 small"></i>';
            $aria_sort = ' aria-sort="descending"';
        }
    }
    $filters[$sort_param] = $key;
    $filters[$dir_param]  = $next_dir;
    $href = h(pg_log_filters_url('view_performance_log.php', $filters, $filter_defaults));
    $th_class = trim($extra_th_classes . ($is_active ? ' table-active' : ''));
    return '<th class="' . $th_class . '"' . $aria_sort . '><a href="' . $href . '" class="text-decoration-none fg-body d-inline-flex align-items-center">' . $label . $arrow . '</a></th>';
}

// ---- Build slowest pages table --------------------------------------------

$slowest_rows = '';
if ($report['slowest']) {
    foreach ($report['slowest'] as $r) {
        $slowest_rows .= '
            <tr>
                <td>' . pmon_area_badge($r['area']) . '</td>
                <td><code>' . h(pg_perf_label_display($r['label'])) . '</code></td>
                <td class="text-end">' . pg_format_number((int) $r['hits'], 0) . '</td>
                <td class="text-end ' . pmon_duration_class(round((float) $r['avg_ms'])) . '">' . pg_format_number(round((float) $r['avg_ms']), 0) . ' ms</td>
                <td class="text-end ' . pmon_duration_class((int) $r['max_ms']) . '">' . pg_format_number((int) $r['max_ms'], 0) . ' ms</td>
                <td class="text-end">' . pmon_format_kb($r['avg_kb']) . '</td>
                <td class="text-end">' . pmon_format_kb($r['max_kb']) . '</td>
                <td class="text-end">' . pg_format_number(round((float) $r['avg_cpu']), 0) . ' ms</td>'
                . ($has_query_stats
                    ? '<td class="text-end">' . pg_format_number((float) $r['avg_queries'], 0) . '</td>
                <td class="text-end">' . pg_format_number((int) $r['max_queries'], 0) . '</td>'
                    : '') . '
            </tr>';
    }
} else {
    $slowest_rows = '<tr><td colspan="' . ($has_query_stats ? 10 : 8) . '" class="text-center fg-secondary py-7">' . ($unread ? '&mdash;' : lang('No data yet for the selected period.')) . '</td></tr>';
}

// ---- Build memory-hungry pages table --------------------------------------

$memory_rows = '';
if ($report['memory']) {
    foreach ($report['memory'] as $r) {
        $memory_rows .= '
            <tr>
                <td>' . pmon_area_badge($r['area']) . '</td>
                <td><code>' . h(pg_perf_label_display($r['label'])) . '</code></td>
                <td class="text-end">' . pg_format_number((int) $r['hits'], 0) . '</td>
                <td class="text-end fw-bold">' . pmon_format_kb($r['max_kb']) . '</td>
                <td class="text-end">' . pmon_format_kb($r['avg_kb']) . '</td>
                <td class="text-end ' . pmon_duration_class(round((float) $r['avg_ms'])) . '">' . pg_format_number(round((float) $r['avg_ms']), 0) . ' ms</td>
            </tr>';
    }
} else {
    $memory_rows = '<tr><td colspan="6" class="text-center fg-secondary py-7">' . ($unread ? '&mdash;' : lang('No data yet for the selected period.')) . '</td></tr>';
}

// ---- Build recent slow requests table -------------------------------------

$recent_rows = '';
if ($recent_slow_result && mysqli_num_rows($recent_slow_result) > 0) {
    while ($r = mysqli_fetch_assoc($recent_slow_result)) {
        $when = prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $r['log_timestamp']), 'date and time');
        $label = ($r['area'] === 'frontend' && $r['request_url'] !== '')
            ? $r['request_url']
            : $r['script_name'];
        $recent_rows .= '
            <tr>
                <td><small class="fg-secondary">' . h($when) . '</small></td>
                <td>' . pmon_area_badge($r['area']) . '</td>
                <td><code>' . h($label) . '</code>'
                    . ($r['query_string'] !== ''
                        ? '<div class="pg-text-meta fg-secondary text-break">?' . h(mb_substr($r['query_string'], 0, 160)) . '</div>'
                        : '')
                    . ($r['ip_address'] !== '' || $r['user_agent'] !== ''
                        ? '<div class="pg-text-meta fg-secondary text-break">'
                            . ($r['ip_address'] !== '' ? '<span class="font-monospace">' . h($r['ip_address']) . '</span> ' : '')
                            . h(mb_substr($r['user_agent'], 0, 80))
                          . '</div>'
                        : '') . '</td>
                <td><span class="badge theme-secondary">' . h($r['method']) . '</span></td>
                <td class="text-end"><span class="badge ' . ((int) $r['http_status'] >= 400 ? 'theme-danger' : 'badge-subtle theme-success') . '">' . (int) $r['http_status'] . '</span></td>
                <td class="text-end ' . pmon_duration_class((int) $r['duration_ms']) . '">' . pg_format_number((int) $r['duration_ms'], 0) . ' ms</td>
                <td class="text-end">' . pmon_format_kb($r['peak_memory_kb']) . '</td>
                <td class="text-end">' . pg_format_number((int) $r['cpu_user_ms'] + (int) $r['cpu_system_ms'], 0) . ' ms</td>'
                . ($has_query_log ? '<td class="text-end">' . pg_format_number((int) $r['query_count'], 0) . '</td>' : '') . '
            </tr>';
    }
} else {
    $recent_rows = '<tr><td colspan="' . ($has_query_log ? 9 : 8) . '" class="text-center fg-secondary py-7">' . (!$recent_slow_result ? '&mdash;' : lang('No slow requests were recorded in this period.')) . '</td></tr>';
}

// ---- Sortable column headers ----------------------------------------------

$slowest_thead =
    '<tr>'
    . pmon_sort_header('area',    lang('Area'),         'slow_sort', 'slow_dir', $filters, $filter_defaults)
    . pmon_sort_header('label',   lang('Page'),         'slow_sort', 'slow_dir', $filters, $filter_defaults)
    . pmon_sort_header('hits',    lang('Hits'),         'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('avg_ms',  lang('Avg Time'),     'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('max_ms',  lang('Max Time'),     'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('avg_kb',  lang('Avg Memory'),   'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('max_kb',  lang('Peak Memory'),  'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('avg_cpu', lang('Avg CPU'),      'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
    . ($has_query_stats
        ? pmon_sort_header('avg_queries', lang('Avg Queries'), 'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
          . pmon_sort_header('max_queries', lang('Max Queries'), 'slow_sort', 'slow_dir', $filters, $filter_defaults, 'text-end')
        : '')
    . '</tr>';

$memory_thead =
    '<tr>'
    . pmon_sort_header('area',   lang('Area'),        'mem_sort', 'mem_dir', $filters, $filter_defaults)
    . pmon_sort_header('label',  lang('Page'),        'mem_sort', 'mem_dir', $filters, $filter_defaults)
    . pmon_sort_header('hits',   lang('Hits'),        'mem_sort', 'mem_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('max_kb', lang('Peak Memory'), 'mem_sort', 'mem_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('avg_kb', lang('Avg Memory'),  'mem_sort', 'mem_dir', $filters, $filter_defaults, 'text-end')
    . pmon_sort_header('avg_ms', lang('Avg Time'),    'mem_sort', 'mem_dir', $filters, $filter_defaults, 'text-end')
    . '</tr>';

// ---- Output ---------------------------------------------------------------

echo pg_page_shell(array(
    'title' => lang('Performance Log'),
    'extra classes' => 'setting pg-measure-list',
    'icon' => 'setting',
    'heading' => lang('Performance Log'),
    'heading_description' => h(lang('Per-request runtime metrics recorded after each response is flushed to the client.')),
));

// A period whose read did not finish shows a dash, never a zero.
$figures = array(
    pg_report_view_figure(lang('Total Requests'), $unread ? '—' : pg_format_number($total, 0), 'bi-activity', 'blue'),
    pg_report_view_figure(
        lang('Average Duration'),
        $unread ? '—' : pg_format_number(round((float) $summary['avg_duration']), 0) . ' ms',
        'bi-stopwatch',
        'amber',
        $unread ? '' : lang(array(
            'string' => '{var:1} slow request{suffix:1}',
            'vars'   => pg_format_number($slow_total, 0),
            'suffix' => ($slow_total == 1 ? '' : 's'),
        )) . ' · ' . lang('max') . ': ' . pg_format_number((int) $summary['max_duration'], 0) . ' ms'
    ),
    pg_report_view_figure(
        lang('Average Peak Memory'),
        $unread ? '—' : pmon_format_kb($summary['avg_memory']),
        'bi-memory',
        'violet',
        $unread ? '' : lang('Peak') . ': ' . pmon_format_kb($summary['max_memory'])
    ),
    pg_report_view_figure(lang('Average CPU Time'), $unread ? '—' : pg_format_number(round((float) $summary['avg_cpu']), 0) . ' ms', 'bi-cpu', 'teal', lang('User + system')),
);

// The toolbar: the period and area selects, the search, the clear dialog's
// button at the right end.
$filter_keep = array_keys($filter_defaults);

echo '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'search'   => array(
            pg_filter_select('range', pg_log_periods(), $range, array('keep' => $filter_keep, 'label' => lang('Period'), 'icon' => 'calendar3', 'action' => 'view_performance_log.php', 'id' => 'perf_log_range')),
            pg_filter_select('area', $area_options, $area, array('keep' => $filter_keep, 'label' => lang('Area'), 'icon' => 'window', 'action' => 'view_performance_log.php', 'id' => 'perf_log_area')),
            '<form action="view_performance_log.php" method="get" class="pg-toolbar-filter disable_shortcut d-inline-flex gap-2 align-items-center" role="search">
            ' . pg_log_filters_hidden($filters, $filter_defaults, 'search') . '
            <div class="input-group input-group-sm w-auto flex-nowrap">
                <label for="perf_log_search" class="input-group-text" title="' . h(lang('Search')) . '"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">' . lang('Search') . '</span></label>
                <input type="search" id="perf_log_search" name="search" value="' . h($search) . '" class="form-control form-control-sm w-auto" maxlength="200" placeholder="' . h(lang('Search by page...')) . '">
            </div>
            <button type="submit" class="pg-icon-button" aria-label="' . h(lang('Search')) . '"><i class="bi bi-search" aria-hidden="true"></i></button>
        </form>',
        ),
        'overflow' => $can_clear ? '<button type="button" class="pg-icon-button" data-bs-toggle="dialog" data-bs-target="#perf-log-clear-modal" title="' . h(lang('Clear all performance log data')) . '" aria-label="' . h(lang('Clear all performance log data')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>' : '',
    ), array('class' => 'mb-5')) . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . $unread_notice . '

            <!-- Clear-all confirm modal: TRUNCATE the perf_log table.
                 Posts back to this page with submit_clear=1 + the standard
                 CSRF token (same pattern other destructive admin actions
                 follow). The address keeps the active filters, so the user
                 lands on the same view, just empty. -->
            <dialog class="dialog pg-dialog-centered" id="perf-log-clear-modal" aria-labelledby="perf-log-clear-title">
                        <form action="' . h($list_url) . '" method="post">
                            ' . get_token_field() . '
                            <input type="hidden" name="submit_clear" value="1">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="perf-log-clear-title"><i class="bi bi-exclamation-triangle fg-danger me-3"></i>' . lang('Clear Performance Log') . '</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                            </div>
                            <div class="dialog-body">
                                <p>' . lang('Are you sure you want to delete ALL performance log records? This action cannot be undone.') . '</p>
                                <p class="small fg-secondary mb-0">' . lang('New requests will start populating the log again immediately.') . '</p>
                            </div>
                            <div class="dialog-footer">
                                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                                <button type="submit" class="btn btn-solid theme-danger"><i class="bi bi-trash me-1"></i>' . lang('Clear All Data') . '</button>
                            </div>
                        </form>
            </dialog>

            <div class="mb-7">' . pg_report_figures_html($figures) . '</div>

            <div class="card mb-12">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Slowest Pages (by average)') . '</h2>
                <div class="card-body p-0">
                    <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table">
                        <thead>' . $slowest_thead . '</thead>
                        <tbody>' . $slowest_rows . '</tbody>
                    </table>
                    </div>
                </div>
            </div>

            <div class="card mb-12">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Most Memory-Intensive Pages') . '</h2>
                <div class="card-body p-0">
                    <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table">
                        <thead>' . $memory_thead . '</thead>
                        <tbody>' . $memory_rows . '</tbody>
                    </table>
                    </div>
                </div>
            </div>

            <div class="card mb-12">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Slowest Individual Requests') . '</h2>
                <div class="card-body p-0">
                    <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table">
                        <thead>
                            <tr>
                                <th>' . lang('Time') . '</th>
                                <th>' . lang('Area') . '</th>
                                <th>' . lang('Page') . '</th>
                                <th>' . lang('HTTP method') . '</th>
                                <th class="text-end">' . lang('Status') . '</th>
                                <th class="text-end">' . lang('Duration') . '</th>
                                <th class="text-end">' . lang('Peak Memory') . '</th>
                                <th class="text-end">' . lang('CPU') . '</th>'
                                . ($has_query_log ? '<th class="text-end">' . lang('Queries') . '</th>' : '') . '
                            </tr>
                        </thead>
                        <tbody>' . $recent_rows . '</tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>' . output_footer();

// The notices were printed above; without this the clear notice would come
// back on every later visit.
$liveform->remove_form();
