<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widgets - the loader behind api.php's get_widget_data action.
 *
 * Every widget lives in its own file, includes/dashboard/widgets/widget_<id>.php,
 * and defines one function:
 *
 *     function pg_dashboard_widget_<id>($request, $user)
 *
 * $request is the decoded API request and $user the row validate_user()
 * returned. A widget checks its own access and returns an array with
 * 'status' ('success' or 'error'), 'message' and, on success, 'data' - the
 * card's HTML. It never echoes or exits; api.php respond()s with whatever this
 * loader returns, so a request loads only the widget it asked for.
 *
 * Widgets 21 and 22 are the two halves of the Firewall card. Widget 21 builds
 * the event half and calls pg_dashboard_widget_22($request, $user, $waf_panel),
 * which adds the threat half and returns both; a direct request for widget 22
 * answers with the threat half alone.
 *
 * The helpers the widgets share - the list row and its section heading, the
 * headline with its sparkline, the eight-day counts behind it, the ink colour
 * for a tile - are defined below the loader, so every widget file has them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The gate every widget file checks.
define('PG_DASHBOARD_WIDGETS', true);

/**
 * @param array $request
 * @param array $user
 * @return array
 */
function pg_dashboard_widget_run($request, $user)
{
    $widget_id = isset($request['widget_id']) ? $request['widget_id'] : '';

    if (is_int($widget_id)) {
        $widget_id = (string) $widget_id;
    }

    $invalid = array(
        'status' => 'error',
        'message' => 'Invalid widget id.'
    );

    // The id becomes part of a file path, so only the known shapes pass.
    if ((!is_string($widget_id)) || (!preg_match('/^(clock|[1-9][0-9]{0,2})$/D', $widget_id))) {
        return $invalid;
    }

    $file = PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_' . $widget_id . '.php';

    if (!is_file($file)) {
        return $invalid;
    }

    require_once($file);

    $handler = 'pg_dashboard_widget_' . $widget_id;

    if (!function_exists($handler)) {
        return $invalid;
    }

    return $handler($request, $user);
}

/**
 * Several widgets in one request: the batch behind api.php's get_widgets_data.
 *
 * The dashboard used to ask for every card on its own, so a screen of twenty
 * cards cost twenty requests, and each of them paid for the whole bootstrap --
 * init.php, the firewall, the session, the database connection -- before it
 * ran a single query of its own. On a server with a handful of PHP workers the
 * requests also queued behind each other, which is most of what a slow
 * dashboard was. One request pays the bootstrap once.
 *
 * Every id goes through pg_dashboard_widget_run() exactly as a single request
 * would, so each widget keeps its own access check and its own answer. Ids
 * are taken as they come, duplicates dropped, and capped so a request cannot
 * ask for an unbounded amount of work.
 *
 * @param array $request the decoded API request; 'widget_ids' is the list
 * @param array $user
 * @return array 'status', 'message' and 'widgets' (id => widget response)
 */
function pg_dashboard_widgets_run_many($request, $user)
{
    $ids = (isset($request['widget_ids']) && is_array($request['widget_ids'])) ? $request['widget_ids'] : array();
    $answers = array();

    foreach ($ids as $widget_id) {

        if (is_int($widget_id)) {
            $widget_id = (string) $widget_id;
        }

        if (!is_string($widget_id) || isset($answers[$widget_id])) {
            continue;
        }

        if (count($answers) >= 40) {
            break;
        }

        $answers[$widget_id] = pg_dashboard_widget_run(array('widget_id' => $widget_id) + $request, $user);
    }

    return array(
        'status' => 'success',
        'message' => 'Action Success',
        'widgets' => $answers,
    );
}

// Midnight $days calendar days before $midnight. A day is not always 86,400
// seconds: across a clock change it is 23 or 25 hours, and subtracting
// seconds lands on 23:00 of the day before or 01:00, so a window would start
// on the wrong date or an hour off.
function pg_dashboard_days_back($midnight, $days)
{
    return (int) strtotime('-' . (int) $days . ' days', (int) $midnight);
}

// The same moment a year earlier. 29 February, which the year before does not
// have, is set against 28 February; "-1 year" alone runs over to 1 March.
function pg_dashboard_year_back($time)
{
    return (int) strtotime((date('m-d', (int) $time) === '02-29') ? '-1 year -1 day' : '-1 year', (int) $time);
}

// Where the last year's window of a period starts: $days days that end on the
// day a year before $midnight, the period's last. They start on the same date
// a year back, or a day before it when the period holds a 29 February, so the
// window is never a day shorter than the period.
function pg_dashboard_year_back_start($midnight, $days)
{
    return min(
        pg_dashboard_year_back(pg_dashboard_days_back($midnight, $days - 1)),
        pg_dashboard_days_back(pg_dashboard_year_back($midnight), $days - 1)
    );
}

// The address of a list screen opened on the period a dashboard figure
// counted. The list screens copy every request value into their session, so
// the start_/stop_ date parts replace whatever range an earlier visit left
// there; $query carries the list's other filters.
function pg_dashboard_list_url($screen, $query, $start, $stop)
{
    $query['start_month'] = date('m', $start);
    $query['start_day']   = date('d', $start);
    $query['start_year']  = date('Y', $start);
    $query['stop_month']  = date('m', $stop);
    $query['stop_day']    = date('d', $stop);
    $query['stop_year']   = date('Y', $stop);

    return $screen . '?' . http_build_query($query);
}

// Eight daily counts -- seven days ago through today -- for one timestamp
// column, in ONE query.
//
// This replaces what the activity summary widget used to do: eight separate
// COUNT(*) per metric, twenty-four in total on every dashboard load. The counts
// are bucketed with CASE rather than GROUP BY on a formatted date, so the WHERE
// still compares the raw column against a constant and the index on it applies.
// Wrapping the column in FROM_UNIXTIME() to group by day would defeat exactly
// the index that makes this cheap.
//
// $extra is appended to the WHERE and must already be escaped by the caller.
function pg_activity_daily($table, $column, $extra = '')
{
    $midnight = strtotime(date('Y-m-d'));

    // Boundaries first, oldest to newest, so the buckets below read in the same
    // order the chart draws them.
    $edges = array();
    for ($day = 7; $day >= 0; $day--) {
        $edges[] = pg_dashboard_days_back($midnight, $day);
    }

    $sums = array();
    foreach ($edges as $index => $from) {
        // The last bucket is today and has no upper edge: nothing is recorded
        // in the future, and an upper bound of "now" would drop rows written
        // between building this query and running it.
        $to = isset($edges[$index + 1]) ? $edges[$index + 1] : 0;
        $sums[] = ($to > 0)
            ? "SUM(CASE WHEN $column >= $from AND $column < $to THEN 1 ELSE 0 END) AS d$index"
            : "SUM(CASE WHEN $column >= $from THEN 1 ELSE 0 END) AS d$index";
    }

    $row = db_item(
        "SELECT " . implode(', ', $sums) . "
         FROM $table
         WHERE ($column >= " . $edges[0] . ")" . $extra
    );

    $out = array();
    for ($index = 0; $index < 8; $index++) {
        $out[] = isset($row['d' . $index]) ? (int) $row['d' . $index] : 0;
    }

    return $out;
}

// Headline for a list widget: today's count, which way it moved against
// yesterday, the seven day total, and a sparkline of the eight days.
//
// One line rather than the block the pending shipments card uses. That card has
// a dozen rows under it and can spare the height; these three have lists of
// 52px rows, and a headline that cost 100px would take two of them.
function pg_widget_headline($properties)
{
    $series = $properties['series'];
    $unit   = $properties['unit'];
    $rgb    = $properties['rgb'];
    $id     = $properties['id'];

    $today     = (int) end($series);
    $yesterday = (int) $series[count($series) - 2];
    // The series carries eight days so the sparkline has a lead-in point
    // before the week it labels. The total sums the last seven only --
    // today plus six -- because that is what the label says.
    $total     = array_sum(array_slice($series, -7));

    if ($today > $yesterday) {
        $direction = 'up';
        $direction_text = lang('Up from yesterday');
        $arrow = 'bi-caret-up-fill';
        $color = 'fg-success';
    } elseif ($today < $yesterday) {
        $direction = 'down';
        $direction_text = lang('Down from yesterday');
        $arrow = 'bi-caret-down-fill';
        $color = 'fg-danger';
    } else {
        $direction = 'flat';
        $direction_text = lang('Unchanged from yesterday');
        $arrow = 'bi-dash';
        $color = 'fg-secondary';
    }

    return '
    <div class="pg-head">
        <div class="pg-head-line">
            <span class="pg-head-num">' . pg_format_number($today, 0) . '</span>
            <span class="pg-head-unit fg-secondary">' . $unit . '</span>
            <i class="bi ' . $arrow . ' pg-head-dir ' . $color . '" title="' . h(lang('Compared to yesterday')) . '" aria-hidden="true"></i>
            <span class="visually-hidden">' . h($direction_text) . '</span>
            <span class="pg-head-total fg-secondary">' . lang(array(
                'string' => 'in 7 days {var:1}',
                'vars' => '<b>' . pg_format_number($total, 0) . '</b>',
            )) . '</span>
        </div>
        <span class="pg-head-spark"><canvas id="' . $id . '" data-series="' . h(json_encode($series)) . '" data-rgb="' . $rgb . '"></canvas></span>
    </div>
    <script>(function(){
        var el = document.getElementById(' . json_encode($id) . ');
        if (!el || typeof Chart === "undefined") return;
        var series = JSON.parse(el.getAttribute("data-series"));
        var rgb = el.getAttribute("data-rgb");
        new Chart(el.getContext("2d"), {
            type: "line",
            data: { labels: series.map(function(_, i){ return i; }), datasets: [{
                data: series,
                borderColor: "rgba("+rgb+",1)", backgroundColor: "rgba("+rgb+",.16)",
                borderWidth: 1.6, fill: true, tension: 0.35, pointRadius: 0
            }]},
            options: {
                animation: false, responsive: true, maintainAspectRatio: false,
                plugins: { legend:{display:false}, tooltip:{enabled:false} },
                scales: { x:{display:false}, y:{display:false, beginAtZero:true} },
                events: []
            }
        });
    })();</script>';
}

// Dashboard list row. Every widget that renders a list builds its rows through
// this, so the cards read as one surface instead of a dozen dialects: an accent
// tile, a bold title with an optional value beside it, a muted second line, and
// an arrow. The shape is styled in backend.src.css (.pg-row-*), which is also
// what lets welcome.php reuse the same boxes for the loading skeleton.
//
// Values arrive already escaped, because several callers legitimately pass
// markup: a product thumbnail, a Bootstrap icon, a formatted amount.
//
// 'color' overrides the tile colour. The rule: the tile is the card's accent,
// so a card reads as one thing, EXCEPT where the row's state is exceptional
// and worth breaking the pattern for -- a cancelled order, an offer expiring
// in three days -- or where the row, not the card, is what the colour
// identifies, as pending shipments does with carriers. Two normal states of
// the same kind are told apart by the glyph, not by colour.
//
// A row with no 'href' renders as a div and drops the arrow, so a list that
// leads nowhere does not advertise a click that will not happen.
//
// 'data' is a map of data-* attributes for the row's own element -- the kind
// a filterable list sorts its rows by. Keys are letters, digits and dashes;
// values are escaped here.
function pg_widget_row($properties)
{
    $href   = $properties['href']   ?? '';
    $badge  = $properties['badge']  ?? '';
    $name   = $properties['name']   ?? '';
    $aside  = $properties['aside']  ?? '';
    $meta   = $properties['meta']   ?? '';
    $color  = $properties['color']  ?? '';
    $target = $properties['target'] ?? '';

    $small = !empty($properties['small']);
    $muted = !empty($properties['muted']);
    $extra = $properties['class'] ?? '';

    // Nested anchors do not parse: the moment the browser meets an inner <a>
    // inside the row's own one it closes the row, and everything after that
    // point -- the rest of the meta line, the arrow -- lands in the list as a
    // sibling instead of inside the box. Log messages arrive with their URLs
    // already linkified, so a row that is itself a link keeps the text and
    // drops the inner tags. The row's own href is where it goes.
    if ($href !== '') {
        $name  = pg_strip_anchor_tags($name);
        $aside = pg_strip_anchor_tags($aside);
        $meta  = pg_strip_anchor_tags($meta);
    }

    $output_aside  = ($aside !== '') ? '<span class="pg-row-aside fg-secondary">' . $aside . '</span>' : '';
    $output_meta   = ($meta !== '') ? '<span class="pg-row-meta d-block fg-secondary">' . $meta . '</span>' : '';
    // A row that sets its own tile colour has to bring its own glyph colour
    // with it, because the CSS variable pairing only covers the card accents.
    $output_color = ($color !== '')
        ? ' style="background:' . $color . ';color:' . pg_readable_ink($color) . '"'
        : '';
    $output_target = ($target !== '') ? ' target="' . $target . '" rel="noopener"' : '';

    $output_data = '';
    foreach ((array) ($properties['data'] ?? array()) as $data_key => $data_value) {
        if (preg_match('/^[a-z0-9-]+$/D', (string) $data_key)) {
            $output_data .= ' data-' . $data_key . '="' . h((string) $data_value) . '"';
        }
    }

    // A real link rather than an onclick handler, so the row is reachable by
    // keyboard and opens in a new tab on middle click like any other link.
    $class = 'pg-row' . ($small ? ' pg-row-sm' : '') . ($muted ? ' fg-2' : '')
        . ($extra !== '' ? ' ' . $extra : '');

    if ($href !== '') {
        $open  = '<a href="' . $href . '" class="' . $class . '"' . $output_target . $output_data . '>';
        $close = '<i class="bi bi-arrow-right fg-secondary pg-row-go"></i></a>';
    } else {
        $open  = '<div class="' . $class . '"' . $output_data . '>';
        $close = '</div>';
    }

    return $open . '
        <span class="pg-row-badge"' . $output_color . '>' . $badge . '</span>
        <span class="pg-row-text">
            <span class="pg-row-line">
                <span class="pg-row-name">' . $name . '</span>
                ' . $output_aside . '
            </span>
            ' . $output_meta . '
        </span>
        ' . $close;
}

// Removes <a> and </a> while leaving the text and any other markup -- an icon,
// a <time>, a thumbnail -- untouched. Only the tags go, so nothing the caller
// meant to show is lost.
function pg_strip_anchor_tags($html)
{
    return preg_replace('#</?a\b[^>]*>#i', '', (string) $html);
}

// White or near-black, whichever reads better on the given background. Mid-tone
// brand colours are the problem case: white on #f59e0b is 2.15:1, which fails
// even the 3:1 that a graphical object needs, and some tiles hold initials,
// which is text and wants 4.5:1. Relative luminance per WCAG 2.1.
function pg_readable_ink($hex)
{
    $hex = ltrim((string) $hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return '#fff';
    }

    $luminance = 0;
    $weights = array(0.2126, 0.7152, 0.0722);
    foreach (array(0, 2, 4) as $index => $offset) {
        $channel = hexdec(substr($hex, $offset, 2)) / 255;
        $channel = ($channel <= 0.03928)
            ? $channel / 12.92
            : pow(($channel + 0.055) / 1.055, 2.4);
        $luminance += $weights[$index] * $channel;
    }

    // 0.0593 is #18181b's relative luminance plus the same 0.05 offset.
    $against_white = 1.05 / ($luminance + 0.05);
    $against_dark  = ($luminance + 0.05) / 0.0593;

    return ($against_white >= $against_dark) ? '#fff' : '#18181b';
}

// Section heading inside a list, for the widgets that group their rows --
// "Top Pages" over "Top Products", "Expiring Soon" over the rest.
function pg_widget_row_heading($label, $aside = '')
{
    return '<div class="pg-row-heading fg-secondary">' . $label
        . (($aside !== '') ? '<span class="pg-row-aside">' . $aside . '</span>' : '')
        . '</div>';
}

// Seven tiny bars for a week of daily counts, drawn in CSS rather than on a
// canvas. A filter list carries one per entry, and seven Chart.js instances
// for a few pixels each would cost more to build and tear down on every
// refresh than the whole card costs to fetch.
//
// The tallest day fills the box and the rest are drawn against it; a week
// with nothing in it draws seven stubs, so the shape is still there to read
// as "quiet" rather than as missing.
//
// The bars are aria-hidden. $label, when not null, adds the week's total as
// visually hidden text ("in 7 days 42", after "$label: " when $label is not
// empty) for a card that has no other text copy of the week.
function pg_widget_bars($series, $label = null)
{
    $series = array_slice(array_map('intval', (array) $series), -7);
    $top = max(1, max(array_merge(array(0), $series)));
    $out = '';

    foreach ($series as $value) {
        $out .= '<i style="height:' . max(8, (int) round(($value / $top) * 100)) . '%"'
            . (($value > 0) ? '' : ' class="is-zero"') . '></i>';
    }

    $summary = '';

    if ($label !== null) {
        $summary = '<span class="visually-hidden">'
            . (($label !== '') ? h($label) . ': ' : '')
            . lang(array('string' => 'in 7 days {var:1}', 'vars' => pg_format_number(array_sum($series), 0)))
            . '</span>';
    }

    return '<span class="pg-bars" aria-hidden="true">' . $out . '</span>' . $summary;
}

// One entry of a filter list or a lane strip: the switch a card's rows are
// sorted by. The card body marks itself data-pg-filterable and the page
// script does the rest -- it shows the rows whose data-kind matches the
// entry's data-pg-filter, remembers the choice per card, and puts it back
// after every refresh, so a refresh never throws the reader back to "all".
//
// $properties: key, label, icon (Bootstrap class), color (CSS colour for the
// icon tile), count (shown when not ''), count_class, count_text (what a
// screen reader hears in place of the bare count, e.g. "3 today"), sub (a
// second line, already escaped), bars (a daily series for pg_widget_bars,
// read as the week's total), title.
function pg_widget_filter($properties)
{
    $key   = (string) ($properties['key'] ?? 'all');
    $color = (string) ($properties['color'] ?? '');
    $count = (string) ($properties['count'] ?? '');
    $count_text = (string) ($properties['count_text'] ?? '');
    $sub   = (string) ($properties['sub'] ?? '');

    $output_color = ($color !== '')
        ? ' style="--pg-k:' . h($color) . ';--pg-k-ink:' . pg_readable_ink($color) . '"'
        : '';

    // The colour rides the button rather than the tile, so the day bars and
    // the count beside the label are drawn in the same colour as the tile.
    return '<button type="button" class="pg-filter" data-pg-filter="' . h($key) . '" aria-pressed="false"'
        . ((($properties['title'] ?? '') !== '') ? ' title="' . h($properties['title']) . '"' : '')
        . $output_color . '>'
        . '<span class="pg-filter-ico"><i class="bi ' . h((string) ($properties['icon'] ?? 'bi-dot')) . '"></i></span>'
        . '<span class="pg-filter-text">'
        . '<span class="pg-filter-label">' . h((string) ($properties['label'] ?? '')) . '</span>'
        . (($sub !== '') ? '<span class="pg-filter-sub">' . $sub . '</span>' : '')
        . '</span>'
        . (isset($properties['bars']) ? pg_widget_bars($properties['bars'], '') : '')
        . (($count !== '')
            ? '<span class="pg-filter-count ' . h((string) ($properties['count_class'] ?? '')) . '"'
                . (($count_text !== '') ? ' aria-hidden="true">' . h($count) . '</span><span class="visually-hidden">' . h($count_text) : '>' . h($count))
                . '</span>'
            : '')
        . '</button>';
}

// A card of lanes, the way the Operations Desk lays out what the shop owes:
// one .pg-filter tile per lane across the top with its count, and the pressed
// lane's own list filling the rest of the card. Each lane brings a whole body,
// so one item may sit in two lanes -- a task due today is in "Today" and in
// "Open" -- which a filter over one list of rows could not do.
//
// $lanes: key => label, icon, color, count (int), sub (escaped), body (markup),
// urgent (bool, the count in red). A lane with nothing in it shows a green
// check in place of its icon. $default is the lane that opens; '' picks the
// first urgent lane with something in it, then the first with anything.
function pg_widget_lanes($name, $label, $lanes, $default = '')
{
    if ($default === '') {
        foreach ($lanes as $key => $lane) {
            if (!empty($lane['urgent']) && ((int) $lane['count'] > 0)) {
                $default = (string) $key;
                break;
            }
        }
    }

    if ($default === '') {
        foreach ($lanes as $key => $lane) {
            if ((int) $lane['count'] > 0) {
                $default = (string) $key;
                break;
            }
        }
    }

    if ($default === '') {
        $default = (string) key($lanes);
    }

    $output_tiles = '';
    $output_bodies = '';

    foreach ($lanes as $key => $lane) {

        $clear = ((int) $lane['count'] === 0);

        $output_tiles .= pg_widget_filter(array(
            'key'         => (string) $key,
            'label'       => $lane['label'],
            'icon'        => $clear ? 'bi-check2-circle' : $lane['icon'],
            'color'       => $clear ? '#10b981' : $lane['color'],
            'count'       => pg_format_number((int) $lane['count'], 0),
            'count_class' => $clear ? 'is-clear' : (!empty($lane['urgent']) ? 'is-urgent' : ''),
            'sub'         => (string) ($lane['sub'] ?? ''),
        ));

        $output_bodies .= '<div class="pg-ops-lane d-none" data-kind="' . h((string) $key) . '">' . $lane['body'] . '</div>';
    }

    return '
    <div class="card-body p-0 pg-ops" data-pg-filterable="' . h($name) . '" data-pg-default="' . h($default) . '">
        <div class="pg-lanes" role="group" aria-label="' . h($label) . '">' . $output_tiles . '</div>
        <div class="pg-ops-body">' . $output_bodies . '</div>
    </div>';
}

/**
 * The reader's workspace rights when the dashboard may show workspace cards,
 * or null when it may not.
 *
 * The same gate as the workspace strip under the greeting: the module is on,
 * the account may use it (staff below role 3, or the workspace permission),
 * and ws_rights() counts it as a member -- a profile can take an account out
 * of the team, and only ws_rights() reads that. Loads the module when it
 * answers yes, so a card can call into it straight away.
 *
 * @param array  $user the row validate_user() returned
 * @param string $part a part of the module that is enough (ws_part()), '' for
 *                     all of it
 * @return array|null ws_rights()
 */
function pg_dashboard_workspace_rights($user, $part = '')
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return null;
    }

    if (!(((int) $user['role'] < 3) || (defined('USER_MANAGE_WORKSPACE') && USER_MANAGE_WORKSPACE))) {
        return null;
    }

    if ($part === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');
        ws_part($part);
    }

    if (!ws_enabled()) {
        return null;
    }

    $rights = ws_rights($user);

    return !empty($rights['member']) ? $rights : null;
}

/**
 * The line under a site log row in the Activity card: the description and,
 * when the row has one, the address it came from.
 *
 * @param string $description The row's log_description.
 * @param string $ip          The row's log_ip.
 * @return string HTML.
 */
function pg_dashboard_log_meta($description, $ip)
{
    $meta = h(trim(preg_replace('/\s+/', ' ', (string) $description)));

    if ((string) $ip !== '') {
        $meta .= ' &middot; ' . h(lang(array('string' => 'IP {var:1}', 'vars' => array((string) $ip))));
    }

    return $meta;
}
