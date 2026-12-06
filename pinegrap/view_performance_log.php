<?php
/**
 * PineGrap - Enterprise Website Platform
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
$liveform = new liveform('view_performance_log');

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
    // Preserve the active filters so the user lands back on the same view
    // they were looking at, just empty. `go()` prepends URL_SCHEME +
    // HOSTNAME — we still need to give it the absolute path so the
    // resulting URL is `https://host/<software-dir>/...` (matches the
    // pattern every other admin redirect uses, e.g. add_gift_card.php).
    $_redirect_qs = array();
    foreach (array('range','area','search','slow_sort','slow_dir','mem_sort','mem_dir') as $_qk) {
        if (isset($_POST[$_qk]) && $_POST[$_qk] !== '') $_redirect_qs[$_qk] = $_POST[$_qk];
    }
    go(PATH . SOFTWARE_DIRECTORY . '/view_performance_log.php' . ($_redirect_qs ? '?' . http_build_query($_redirect_qs) : ''));
}

// ---- Filters ---------------------------------------------------------------

$range_options = array(
    '1'  => lang('Last 24 hours'),
    '7'  => lang('Last 7 days'),
    '30' => lang('Last 30 days'),
);
// Each filter is one value; one sent as an array (?range[]=x) counts as not
// given: it ended in an error page.
$range = isset($_GET['range']) && is_string($_GET['range']) && isset($range_options[$_GET['range']]) ? $_GET['range'] : '7';
$range_seconds = (int) $range * 86400;
$start_timestamp = time() - $range_seconds;

$area_options = array(
    ''         => lang('All areas'),
    'backend'  => lang('Backend'),
    'frontend' => lang('Frontend'),
);
$area = isset($_GET['area']) && is_string($_GET['area']) && isset($area_options[$_GET['area']]) ? $_GET['area'] : '';

// Free-text search across request_url + script_name. Trim to drop accidental whitespace,
// cap length to keep query plans sane on a heavily indexed table. The cap counts
// characters, so a multi-byte letter is never cut in half (a broken byte sequence
// printed back as an empty box).
$search = pg_log_search_term(isset($_GET['search']) ? $_GET['search'] : '', 200);

$where = "WHERE log_timestamp >= " . (int) $start_timestamp;
if ($area !== '') {
    $where .= " AND area = '" . escape($area) . "'";
}
if ($search !== '') {
    // escape_like protects against % and _ being interpreted as wildcards by user input.
    $like = '%' . escape_like($search) . '%';
    $where .= " AND (request_url LIKE '" . escape($like) . "' OR script_name LIKE '" . escape($like) . "')";
}

// Sort whitelists — never interpolate raw GET values into ORDER BY.
// Each entry maps a stable URL key to a SQL expression.
$slow_sort_columns = array(
    'area'    => 'area',
    'label'   => 'label',
    'hits'    => 'hits',
    'avg_ms'  => 'avg_ms',
    'max_ms'  => 'max_ms',
    'avg_kb'  => 'avg_kb',
    'max_kb'  => 'max_kb',
    'avg_cpu' => 'avg_cpu',
);
$mem_sort_columns = array(
    'area'   => 'area',
    'label'  => 'label',
    'hits'   => 'hits',
    'max_kb' => 'max_kb',
    'avg_kb' => 'avg_kb',
    'avg_ms' => 'avg_ms',
);

$slow_sort = (isset($_GET['slow_sort']) && is_string($_GET['slow_sort']) && isset($slow_sort_columns[$_GET['slow_sort']])) ? $_GET['slow_sort'] : 'avg_ms';
$slow_dir  = (isset($_GET['slow_dir']) && is_string($_GET['slow_dir']) && strtolower($_GET['slow_dir']) === 'asc') ? 'asc' : 'desc';

$mem_sort = (isset($_GET['mem_sort']) && is_string($_GET['mem_sort']) && isset($mem_sort_columns[$_GET['mem_sort']])) ? $_GET['mem_sort'] : 'max_kb';
$mem_dir  = (isset($_GET['mem_dir']) && is_string($_GET['mem_dir']) && strtolower($_GET['mem_dir']) === 'asc') ? 'asc' : 'desc';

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

// The query counts arrive with the 2026.4.8 upgrade (8.15). Until then their
// columns are left out of the queries and of the tables below.
$has_query_stats = pg_schema_has('perf_stats', 'total_queries') && pg_schema_has('perf_stats', 'max_queries');
$has_query_log = pg_schema_has('perf_log', 'query_count');

if ($has_query_stats) {
    $slow_sort_columns['avg_queries'] = 'avg_queries';
    $slow_sort_columns['max_queries'] = 'max_queries';

    // The sort was resolved against the list before these keys were added.
    if (isset($_GET['slow_sort']) && is_string($_GET['slow_sort']) && isset($slow_sort_columns[$_GET['slow_sort']])) {
        $slow_sort = $_GET['slow_sort'];
    }
}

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

$summary = mysqli_fetch_assoc(mysqli_query(db::$con,
    "SELECT
        COALESCE(SUM(hits), 0)         AS total,
        COALESCE(SUM(slow_hits), 0)    AS slow_total,
        COALESCE(SUM(total_ms), 0)     AS sum_ms,
        COALESCE(MAX(max_ms), 0)       AS max_duration,
        COALESCE(SUM(total_kb), 0)     AS sum_kb,
        COALESCE(MAX(max_kb), 0)       AS max_memory,
        COALESCE(SUM(total_cpu_ms), 0) AS sum_cpu
    FROM perf_stats $stats_where"));

$total = (int) $summary['total'];

// Averages come out of the sums; a summary table cannot hold an average
// directly, because averaging averages is wrong once the buckets have
// different hit counts.
$summary['avg_duration'] = $total > 0 ? ($summary['sum_ms'] / $total) : 0;
$summary['avg_memory']   = $total > 0 ? ($summary['sum_kb'] / $total) : 0;
$summary['avg_cpu']      = $total > 0 ? ($summary['sum_cpu'] / $total) : 0;

// The percentile is gone on purpose. Computing it needs every individual
// duration, which is exactly the million rows this change stops keeping — and
// the old query walked 1.5 million of them every time this page was opened,
// making the report the slowest thing on the site.
//
// The slow-request count replaces it and is more useful: a percentile tells
// you a number moved, this tells you how many requests crossed the line and
// lets you click through to each one.
$slow_total = (int) $summary['slow_total'];

// ---- Top slowest pages (grouped) ------------------------------------------

// Group key: for frontend, request_url is the meaningful identifier (which page);
// for backend, script_name is (every backend script has a single URL anyway).
// Using a single grouping expression keeps this in one query — COALESCE/IF picks
// the right label per row.
// Ties (Area has two values, many pages share a hit count) are ordered by
// the table's default key, then page and area, so LIMIT always keeps the
// same rows.
$slowest_order = $slow_sort_columns[$slow_sort] . ' ' . strtoupper($slow_dir) . ', avg_ms DESC, label ASC, area ASC';
$slowest_query =
    "SELECT
        label,
        area,
        SUM(hits)                                  AS hits,
        SUM(slow_hits)                             AS slow_hits,
        SUM(total_ms) / GREATEST(SUM(hits), 1)     AS avg_ms,
        MAX(max_ms)                                AS max_ms,
        MIN(min_ms)                                AS min_ms,
        SUM(total_kb) / GREATEST(SUM(hits), 1)     AS avg_kb,
        MAX(max_kb)                                AS max_kb,
        SUM(total_cpu_ms) / GREATEST(SUM(hits), 1) AS avg_cpu"
        . ($has_query_stats ? ",
        SUM(total_queries) / GREATEST(SUM(hits), 1) AS avg_queries,
        MAX(max_queries)                           AS max_queries" : "") . "
    FROM perf_stats
    $stats_where
    GROUP BY label, area
    ORDER BY $slowest_order
    LIMIT 25";

$slowest_result = mysqli_query(db::$con, $slowest_query);

// ---- Top memory-hungry pages -----------------------------------------------

$memory_order = $mem_sort_columns[$mem_sort] . ' ' . strtoupper($mem_dir) . ', max_kb DESC, label ASC, area ASC';
$memory_query =
    "SELECT
        label,
        area,
        SUM(hits)                              AS hits,
        SUM(total_kb) / GREATEST(SUM(hits), 1) AS avg_kb,
        MAX(max_kb)                            AS max_kb,
        SUM(total_ms) / GREATEST(SUM(hits), 1) AS avg_ms
    FROM perf_stats
    $stats_where
    GROUP BY label, area
    ORDER BY $memory_order
    LIMIT 25";

$memory_result = mysqli_query(db::$con, $memory_query);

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

// Build a sortable column header. $base_params are the GET params that should be preserved
// across clicks (range, area, search, plus the OTHER table's sort state). The link toggles
// asc/desc when clicking the active column; otherwise defaults to desc (most useful first).
function pmon_sort_header($key, $label, $sort_param, $dir_param, $current_sort, $current_dir, $base_params, $extra_th_classes = '') {
    $is_active = ($key === $current_sort);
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
    $params = $base_params;
    $params[$sort_param] = $key;
    $params[$dir_param]  = $next_dir;
    $href = 'view_performance_log.php?' . h(http_build_query($params));
    $th_class = trim($extra_th_classes . ($is_active ? ' table-active' : ''));
    return '<th class="' . $th_class . '"' . $aria_sort . '><a href="' . $href . '" class="text-decoration-none fg-body d-inline-flex align-items-center">' . $label . $arrow . '</a></th>';
}

// ---- Build filter form -----------------------------------------------------

// The period keys are numeric, so PHP holds them as integers; $range is the
// string from the address (or the '7' default), compared as a string.
$range_select = '';
foreach ($range_options as $value => $label) {
    $selected = ((string) $value === $range) ? ' selected' : '';
    $range_select .= '<option value="' . h($value) . '"' . $selected . '>' . h($label) . '</option>';
}

$area_select = '';
foreach ($area_options as $value => $label) {
    $selected = ($value === $area) ? ' selected' : '';
    $area_select .= '<option value="' . h($value) . '"' . $selected . '>' . h($label) . '</option>';
}

// ---- Build slowest pages table --------------------------------------------

$slowest_rows = '';
if ($slowest_result && mysqli_num_rows($slowest_result) > 0) {
    while ($r = mysqli_fetch_assoc($slowest_result)) {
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
    $slowest_rows = '<tr><td colspan="' . ($has_query_stats ? 10 : 8) . '" class="text-center fg-secondary py-7">' . lang('No data yet for the selected period.') . '</td></tr>';
}

// ---- Build memory-hungry pages table --------------------------------------

$memory_rows = '';
if ($memory_result && mysqli_num_rows($memory_result) > 0) {
    while ($r = mysqli_fetch_assoc($memory_result)) {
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
    $memory_rows = '<tr><td colspan="6" class="text-center fg-secondary py-7">' . lang('No data yet for the selected period.') . '</td></tr>';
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
    $recent_rows = '<tr><td colspan="' . ($has_query_log ? 9 : 8) . '" class="text-center fg-secondary py-7">' . lang('No slow requests were recorded in this period.') . '</td></tr>';
}

// ---- Sortable column headers ----------------------------------------------

// Each table preserves the other table's sort state (and the global filters)
// when its own headers are clicked, so users can sort one table without
// disturbing the other.
$base_params_slow = array(
    'range'     => $range,
    'area'      => $area,
    'search'    => $search,
    'mem_sort'  => $mem_sort,
    'mem_dir'   => $mem_dir,
);
$base_params_mem = array(
    'range'     => $range,
    'area'      => $area,
    'search'    => $search,
    'slow_sort' => $slow_sort,
    'slow_dir'  => $slow_dir,
);

$slowest_thead =
    '<tr>'
    . pmon_sort_header('area',    lang('Area'),         'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow)
    . pmon_sort_header('label',   lang('Page'),         'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow)
    . pmon_sort_header('hits',    lang('Hits'),         'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . pmon_sort_header('avg_ms',  lang('Avg Time'),     'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . pmon_sort_header('max_ms',  lang('Max Time'),     'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . pmon_sort_header('avg_kb',  lang('Avg Memory'),   'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . pmon_sort_header('max_kb',  lang('Peak Memory'),  'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . pmon_sort_header('avg_cpu', lang('Avg CPU'),      'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
    . ($has_query_stats
        ? pmon_sort_header('avg_queries', lang('Avg Queries'), 'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
          . pmon_sort_header('max_queries', lang('Max Queries'), 'slow_sort', 'slow_dir', $slow_sort, $slow_dir, $base_params_slow, 'text-end')
        : '')
    . '</tr>';

$memory_thead =
    '<tr>'
    . pmon_sort_header('area',   lang('Area'),        'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem)
    . pmon_sort_header('label',  lang('Page'),        'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem)
    . pmon_sort_header('hits',   lang('Hits'),        'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem, 'text-end')
    . pmon_sort_header('max_kb', lang('Peak Memory'), 'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem, 'text-end')
    . pmon_sort_header('avg_kb', lang('Avg Memory'),  'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem, 'text-end')
    . pmon_sort_header('avg_ms', lang('Avg Time'),    'mem_sort', 'mem_dir', $mem_sort, $mem_dir, $base_params_mem, 'text-end')
    . '</tr>';

// ---- Output ---------------------------------------------------------------

echo pg_page_shell(array(
    'title' => lang('Performance Log'),
    'extra classes' => 'setting pg-measure-list',
    'icon' => 'setting',
    'heading' => lang('Performance Log'),
    'heading_description' => h(lang('Per-request runtime metrics recorded after each response is flushed to the client.')),
));

// The toolbar: the filter form at the right end, the clear dialog after it.
echo '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'search'   => '<form action="view_performance_log.php" method="get" class="pg-toolbar-filter disable_shortcut d-inline-flex flex-wrap row-gap-2 gap-2 align-items-center" role="search">
            <input type="hidden" name="slow_sort" value="' . h($slow_sort) . '">
            <input type="hidden" name="slow_dir" value="' . h($slow_dir) . '">
            <input type="hidden" name="mem_sort" value="' . h($mem_sort) . '">
            <input type="hidden" name="mem_dir" value="' . h($mem_dir) . '">
            <div class="input-group input-group-sm w-auto flex-nowrap">
                <label for="perf_log_search" class="input-group-text" title="' . h(lang('Search')) . '"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">' . lang('Search') . '</span></label>
                <input type="search" id="perf_log_search" name="search" value="' . h($search) . '" class="form-control form-control-sm w-auto" maxlength="200" placeholder="' . h(lang('Search by page...')) . '">
            </div>
            <div class="input-group input-group-sm w-auto flex-nowrap">
                <label for="perf_log_range" class="input-group-text" title="' . h(lang('Time Range')) . '"><i class="bi bi-clock-history" aria-hidden="true"></i><span class="visually-hidden">' . lang('Time Range') . '</span></label>
                <select id="perf_log_range" name="range" class="form-control form-control-sm w-auto" onchange="this.form.submit()">' . $range_select . '</select>
            </div>
            <div class="input-group input-group-sm w-auto flex-nowrap">
                <label for="perf_log_area" class="input-group-text" title="' . h(lang('Area')) . '"><i class="bi bi-window" aria-hidden="true"></i><span class="visually-hidden">' . lang('Area') . '</span></label>
                <select id="perf_log_area" name="area" class="form-control form-control-sm w-auto" onchange="this.form.submit()">' . $area_select . '</select>
            </div>
            <button type="submit" class="btn btn-sm btn-solid theme-primary" aria-label="' . h(lang('Search')) . '"><i class="bi bi-search" aria-hidden="true"></i></button>
        </form>',
        'overflow' => $can_clear ? '<button type="button" class="pg-icon-button" data-bs-toggle="dialog" data-bs-target="#perf-log-clear-modal" title="' . h(lang('Clear all performance log data')) . '" aria-label="' . h(lang('Clear all performance log data')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>' : '',
    ), array('class' => 'mb-5')) . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . '

            <!-- Clear-all confirm modal: TRUNCATE the perf_log table.
                 Posts back to this page with submit_clear=1 + the standard
                 CSRF token (same pattern other destructive admin actions
                 follow). Active filters are forwarded so the user lands
                 on the same view, just empty. -->
            <dialog class="dialog pg-dialog-centered" id="perf-log-clear-modal" aria-labelledby="perf-log-clear-title">
                        <form action="view_performance_log.php" method="post">
                            ' . get_token_field() . '
                            <input type="hidden" name="submit_clear" value="1">
                            <input type="hidden" name="range"     value="' . h($range)     . '">
                            <input type="hidden" name="area"      value="' . h($area)      . '">
                            <input type="hidden" name="search"    value="' . h($search)    . '">
                            <input type="hidden" name="slow_sort" value="' . h($slow_sort) . '">
                            <input type="hidden" name="slow_dir"  value="' . h($slow_dir)  . '">
                            <input type="hidden" name="mem_sort"  value="' . h($mem_sort)  . '">
                            <input type="hidden" name="mem_dir"   value="' . h($mem_dir)   . '">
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

            <div class="row mb-7 g-5">
                <div class="col-6 md:col-3">
                    <div class="card h-100">
                        <div class="card-body py-5">
                            <div class="small fg-secondary">' . lang('Total Requests') . '</div>
                            <div class="h4 mb-0 pg-fg-emphasis">' . pg_format_number($total, 0) . '</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 md:col-3">
                    <div class="card h-100">
                        <div class="card-body py-5">
                            <div class="small fg-secondary">' . lang('Average Duration') . '</div>
                            <div class="h4 mb-0 pg-fg-emphasis">' . pg_format_number(round((float) $summary['avg_duration']), 0) . ' <small>ms</small></div>
                            <div class="small fg-secondary">' . lang(array(
                                'string' => '{var:1} slow request{suffix:1}',
                                'vars'   => pg_format_number($slow_total, 0),
                                'suffix' => ($slow_total == 1 ? '' : 's'),
                            )) . ' · ' . lang('max') . ': ' . pg_format_number((int) $summary['max_duration'], 0) . ' ms</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 md:col-3">
                    <div class="card h-100">
                        <div class="card-body py-5">
                            <div class="small fg-secondary">' . lang('Average Peak Memory') . '</div>
                            <div class="h4 mb-0 pg-fg-emphasis">' . pmon_format_kb($summary['avg_memory']) . '</div>
                            <div class="small fg-secondary">' . lang('Peak') . ': ' . pmon_format_kb($summary['max_memory']) . '</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 md:col-3">
                    <div class="card h-100">
                        <div class="card-body py-5">
                            <div class="small fg-secondary">' . lang('Average CPU Time') . '</div>
                            <div class="h4 mb-0 pg-fg-emphasis">' . pg_format_number(round((float) $summary['avg_cpu']), 0) . ' <small>ms</small></div>
                            <div class="small fg-secondary">' . lang('User + system') . '</div>
                        </div>
                    </div>
                </div>
            </div>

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
