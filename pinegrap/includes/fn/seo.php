<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Structured data, Open Graph, robots rules, sitemap ping, tag-cloud keywords, visitor and form-view rollups, and the performance monitor.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
/**
 * Register (or read back) the content item that this request displayed.
 *
 * Visitor tracking records the host page name, and by the time it runs the
 * item slug has already been stripped off the request (get_page.php:92 for
 * catalog detail, :122 for form item view). Every product therefore recorded
 * as 'urun-detay' and every article as 'blog-gorunum', so the hourly figures
 * could not name what was actually read.
 *
 * Render code that has already resolved an item calls this to register it;
 * the rollup writer calls it with no arguments to read it back. Only the
 * type and the primary key are kept — titles are resolved when a report is
 * read so a renamed product renames everywhere, rather than leaving old
 * copies of the title scattered across historical rows.
 *
 * @param string $type '', 'product', 'product_group' or 'form'
 * @param int    $id   Primary key in the matching table
 */
function pg_track_content($type = null, $id = null)
{
    static $item = array('type' => '', 'id' => 0);

    // Reader: called with no arguments.
    if ($type === null) {
        return $item;
    }

    $id = (int) $id;

    if ($id <= 0 || $type === '') {
        return $item;
    }

    // First registration wins. A page may embed several system widgets, and
    // the first one to resolve an item is the one the URL addressed; a
    // related-products widget further down must not overwrite it.
    if ($item['id'] === 0) {
        $item = array('type' => (string) $type, 'id' => $id);
    }

    return $item;
}

/**
 * The style properties the render currently in progress is using.
 *
 * These were constants, which is right for a request - one request renders one
 * page - and wrong for a process that renders many. define() latches the first
 * value, so in the search indexer and the SEO structure pass every page after
 * the first was rendered with the first page's collection and the first page's
 * layout override. get_layout_type() and render_layout() take the override as
 * the page's own layout type, so the wrong template file was used and nobody
 * could see it in the output.
 *
 * A function can be set again. The COLLECTION and STYLE_LAYOUT_TYPE constants
 * are still defined for anything outside the software that reads them; nothing
 * inside it does any more.
 *
 * Called with no argument to read, with a value to set.
 */
function pg_render_collection($collection = null)
{
    static $current = '';

    if ($collection !== null) {
        $current = (string) $collection;
    }

    return $current;
}

/**
 * The layout type the style of the render in progress overrides pages with.
 *
 * Empty when the style does not override anything, which is the normal case.
 * See pg_render_collection() for why this is not a constant.
 */
function pg_render_layout_type($layout_type = null)
{
    static $current = '';

    if ($layout_type !== null) {
        $current = (string) $layout_type;
    }

    return $current;
}

/**
 * Remember that this request produced the page a visitor would see.
 *
 * The performance monitor only measures a render that is representative of
 * what the public gets. Three things are not: a PDF, an RSS feed and an
 * iCalendar file, all served from the same URL as the page; and the same page
 * rendered with the editing toolbar, which carries the toolbar itself and the
 * edit wrappers and is measurably heavier.
 *
 * Registered once by get_page.php when it has decided which of those it is
 * producing. Read by pg_measured_entity(), so the gate covers the catalogue
 * item as well as the page - pg_track_content() is called from deep inside the
 * render and has no idea who is looking, so gating only the page registration
 * would leave an operator's edit-mode reloads landing in the product's own
 * measurements.
 */
function pg_measurable_render($measurable = null)
{
    static $state = false;

    if ($measurable !== null) {
        $state = (bool) $measurable;
    }

    return $state;
}

/**
 * Remember which page this request rendered.
 *
 * pg_track_content() above answers a different question: which catalogue item
 * did the URL address. A plain page addresses none, so on its own it cannot
 * tell the performance monitor whose measurement it is holding.
 *
 * Registered from get_page.php once the page has been sent, and deliberately
 * not from update_visitor_page_data(): that call is behind the VISITOR_TRACKING
 * switch, and an operator turning visitor statistics off should not silently
 * turn the speed half of the SEO score off with it.
 *
 * First registration wins, same as pg_track_content(). A page that renders
 * another page's content through a widget is still the page that was asked for.
 */
function pg_rendered_page($page_id = null)
{
    static $rendered_page_id = 0;

    if (($page_id !== null) && ($rendered_page_id === 0) && ((int) $page_id > 0)) {
        $rendered_page_id = (int) $page_id;
    }

    return $rendered_page_id;
}

/**
 * The record a performance measurement belongs to, as (type, id).
 *
 * A product or a product group carries an SEO score of its own, so a request
 * that resolved to one is measuring that record. Everything else - a plain
 * page, a catalogue listing, a form item view - is measuring the page that
 * rendered it. Form submissions are not scored records, so they fall through
 * to their page rather than being recorded under a type nothing can join to.
 *
 * Returns an empty type when the request resolved to nothing worth scoring,
 * which is the normal answer for a back-end screen or a 404.
 */
function pg_measured_entity()
{
    if (!pg_measurable_render()) {
        return array('type' => '', 'id' => 0);
    }

    $item = pg_track_content();

    if ((($item['type'] === 'product') || ($item['type'] === 'product_group')) && ((int) $item['id'] > 0)) {
        return array('type' => $item['type'], 'id' => (int) $item['id']);
    }

    $page_id = pg_rendered_page();

    if ($page_id > 0) {
        return array('type' => 'page', 'id' => $page_id);
    }

    return array('type' => '', 'id' => 0);
}

/**
 * True when the 2026.4.2 upgrade has added the identity columns to perf_stats.
 *
 * Probed rather than assumed because the monitor writes on every request. An
 * installation that took the code update without running the database upgrade
 * would otherwise have its one INSERT rejected for naming columns that do not
 * exist, and would lose all performance data instead of just the identity.
 * Mirrors pg_visitor_rollup_ready() and pg_sfv_stats_ready().
 *
 * Both columns are required, not just one. The upgrade adds them as two
 * separate ALTERs and bumps the version only after the whole function returns,
 * so a copy that times out between the two - which is what an ALTER on a table
 * of a couple of hundred thousand rows does on an older MySQL - leaves exactly
 * the half-applied state where probing one column says yes and the INSERT then
 * names a column that is not there. Every request would silently record
 * nothing, which is worse than recording no identity.
 */
function pg_perf_stats_has_entity()
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $cached = (pg_schema_has('perf_stats', 'entity_type') && pg_schema_has('perf_stats', 'entity_id'));

    return $cached;
}

/**
 * True when the 2026.4.8 upgrade (8.15) has added the query counts to
 * perf_stats. Both columns, for the reason given above.
 */
function pg_perf_stats_has_queries()
{
    static $cached = null;

    if ($cached === null) {
        $cached = (pg_schema_has('perf_stats', 'total_queries') && pg_schema_has('perf_stats', 'max_queries'));
    }

    return $cached;
}

/**
 * How many queries this request sent to the database.
 *
 * The connection is asked first: its Questions counter (session scope on
 * MySQL and MariaDB alike) counts every statement this connection has sent,
 * the plain mysqli_query() calls included, which pg_db_stats() cannot see.
 * Over a persistent connection ("p:" in DB_HOST) the session outlives the
 * request and the counter would carry earlier requests, so there, and when
 * the status cannot be read, the count of pg_db_run() is used instead.
 *
 * Anything outside 0 - 1,000,000 is reported as 0, for the reason the
 * duration has its sanity gate in perf_monitor_shutdown(): a summary row keeps
 * what it is given.
 *
 * @return int
 */
function pg_perf_request_queries()
{
    $queries = -1;

    $persistent = (defined('DB_HOST') && (strncasecmp((string) DB_HOST, 'p:', 2) === 0));

    if (!$persistent) {
        $status = @mysqli_query(db::$con, "SHOW SESSION STATUS LIKE 'Questions'");

        if ($status) {
            $row = @mysqli_fetch_row($status);

            if (is_array($row) && isset($row[1]) && is_numeric($row[1])) {
                $queries = (int) $row[1];
            }
        }
    }

    if ($queries < 0) {
        $stats = pg_db_stats();
        $queries = (int) $stats['count'];
    }

    if (($queries < 0) || ($queries > 1000000)) {
        $queries = 0;
    }

    return $queries;
}

// perf_monitor_shutdown() groups every request that answered 400 or above
// under its status code ("[404]", "[410]") instead of its URL. Such a bucket
// is not a page: the home page's own label, "[home]", is one, and so is any
// URL, which always starts with a slash.
function pg_perf_is_status_label($label)
{
    return (bool) preg_match('/^\[[0-9]{3}\]$/', (string) $label);
}

// The text a performance list shows for a label: a status bucket is named
// as error responses with its code, a page keeps its URL.
function pg_perf_label_display($label)
{
    if (!pg_perf_is_status_label($label)) {
        return (string) $label;
    }

    return lang(array(
        'string' => 'Error responses ({var:1})',
        'vars'   => substr((string) $label, 1, 3),
    ));
}

/**
 * The Performance Log's grouped read of perf_stats: a row per page and area
 * with the sums and extremes of its hourly buckets, for pg_perf_report().
 *
 * With $by_bucket the buckets are first folded by their key, then by page and
 * area; the answer is the same. The rows come hour by hour from the primary
 * key, so a page's buckets are far apart and each one looks its group up in
 * the temporary table: the 40 character key is found faster there than the
 * long label under its collation. A key stands for one label and area, so
 * MIN() gives back the bucket's own; several keys can share a label (one per
 * record behind it), and the outer grouping adds them up.
 *
 * ORDER BY NULL spares MariaDB's implicit sort of the groups. Pure.
 *
 * @param string $where       the WHERE clause, its values escaped
 * @param bool   $by_bucket   fold by bucket_key first
 * @param bool   $has_queries whether the query count columns exist
 * @return string
 */
function pg_perf_report_sql($where, $by_bucket, $has_queries)
{
    $columns = array(
        'hits' => 'SUM', 'slow_hits' => 'SUM', 'total_ms' => 'SUM', 'min_ms' => 'MIN', 'max_ms' => 'MAX',
        'total_kb' => 'SUM', 'max_kb' => 'MAX', 'total_cpu_ms' => 'SUM',
    );

    if ($has_queries) {
        $columns += array('total_queries' => 'SUM', 'max_queries' => 'MAX');
    }

    $sums = '';

    foreach ($columns as $column => $function) {
        $sums .= ', ' . $function . '(' . $column . ') AS ' . $column;
    }

    $from = 'perf_stats ' . $where;

    if ($by_bucket) {
        $from = '(SELECT MIN(label) AS label, MIN(area) AS area' . $sums . '
            FROM ' . $from . '
            GROUP BY bucket_key
            ORDER BY NULL) AS bucket_sums';
    }

    return 'SELECT label, area' . $sums . '
        FROM ' . $from . '
        GROUP BY label, area
        ORDER BY NULL';
}

/**
 * The Performance Log's summary and both page tables from one grouped read.
 *
 * $groups is one row per page and area for the period (a mysqli_result or an
 * array), carrying the sums and extremes of its hourly perf_stats buckets:
 * label, area, hits, slow_hits, total_ms, min_ms, max_ms, total_kb, max_kb,
 * total_cpu_ms and, when the columns exist, total_queries and max_queries.
 * Grouping perf_stats three times, twice sorted by an aggregate, took most of
 * the screen's time on a large table; the sort of a few thousand groups here
 * is cheap.
 *
 * Each table keeps its SQL order: the chosen column in the chosen direction,
 * then its own default key descending, then page and area ascending. Only the
 * best $limit of each are kept while the rows stream in, so the memory used
 * does not grow with the number of pages.
 *
 * Returns array('summary' => …, 'slowest' => rows, 'memory' => rows); the
 * averages are sums over hits, never an average of averages.
 */
function pg_perf_report($groups, $slow_sort, $slow_dir, $mem_sort, $mem_dir, $limit = 25)
{
    $limit = max(1, (int) $limit);
    $summary = array(
        'total' => 0, 'slow_total' => 0, 'sum_ms' => 0, 'max_duration' => 0,
        'sum_kb' => 0, 'max_memory' => 0, 'sum_cpu' => 0,
    );
    $slowest = array();
    $memory = array();
    $slow_compare = pg_perf_report_comparer($slow_sort, $slow_dir, 'avg_ms');
    $mem_compare = pg_perf_report_comparer($mem_sort, $mem_dir, 'max_kb');

    foreach ($groups as $group) {
        $hits = (int) $group['hits'];
        $divisor = max($hits, 1);
        $row = array(
            'label'     => (string) $group['label'],
            'area'      => (string) $group['area'],
            'hits'      => $hits,
            'slow_hits' => (int) $group['slow_hits'],
            'avg_ms'    => (float) $group['total_ms'] / $divisor,
            'max_ms'    => (int) $group['max_ms'],
            'min_ms'    => (int) $group['min_ms'],
            'avg_kb'    => (float) $group['total_kb'] / $divisor,
            'max_kb'    => (int) $group['max_kb'],
            'avg_cpu'   => (float) $group['total_cpu_ms'] / $divisor,
        );
        if (isset($group['total_queries'])) {
            $row['avg_queries'] = (float) $group['total_queries'] / $divisor;
            $row['max_queries'] = (int) $group['max_queries'];
        }

        $summary['total'] += $hits;
        $summary['slow_total'] += $row['slow_hits'];
        $summary['sum_ms'] += (float) $group['total_ms'];
        $summary['sum_kb'] += (float) $group['total_kb'];
        $summary['sum_cpu'] += (float) $group['total_cpu_ms'];
        $summary['max_duration'] = max($summary['max_duration'], $row['max_ms']);
        $summary['max_memory'] = max($summary['max_memory'], $row['max_kb']);

        $slowest[] = $row;
        $memory[] = $row;

        // Trim now and then rather than on every row: one sort per few
        // hundred rows keeps the work near linear.
        if (count($slowest) >= $limit * 8) {
            usort($slowest, $slow_compare);
            $slowest = array_slice($slowest, 0, $limit);
            usort($memory, $mem_compare);
            $memory = array_slice($memory, 0, $limit);
        }
    }

    usort($slowest, $slow_compare);
    usort($memory, $mem_compare);

    $total = $summary['total'];
    $summary['avg_duration'] = $total > 0 ? $summary['sum_ms'] / $total : 0;
    $summary['avg_memory'] = $total > 0 ? $summary['sum_kb'] / $total : 0;
    $summary['avg_cpu'] = $total > 0 ? $summary['sum_cpu'] / $total : 0;

    return array(
        'summary' => $summary,
        'slowest' => array_slice($slowest, 0, $limit),
        'memory'  => array_slice($memory, 0, $limit),
    );
}

/**
 * pg_perf_report() of a query's result, or null when the database did not
 * hand over every row: the query failed, or an unbuffered read ended with an
 * error among its rows, which the loop over it does not tell from its end.
 *
 * @param mysqli_result|array|false $groups the grouped read
 * @param callable                  $errno  the connection's error number,
 *                                          asked after the last row
 * @return array|null
 */
function pg_perf_report_read($groups, callable $errno, $slow_sort, $slow_dir, $mem_sort, $mem_dir, $limit = 25)
{
    if (!$groups && !is_array($groups)) {
        return null;
    }

    $report = pg_perf_report($groups, $slow_sort, $slow_dir, $mem_sort, $mem_dir, $limit);

    return ((int) call_user_func($errno) === 0) ? $report : null;
}

// The order of one Performance Log page table: $column in $dir, then $key
// descending, then label and area ascending. Text compares without case, as
// the table's collation did when MySQL sorted it.
function pg_perf_report_comparer($column, $dir, $key)
{
    $sign = (strtolower((string) $dir) === 'asc') ? 1 : -1;
    $column = (string) $column;

    return function ($a, $b) use ($column, $sign, $key) {
        $order = 0;
        if (isset($a[$column], $b[$column])) {
            $order = $sign * pg_perf_report_compare_value($a[$column], $b[$column]);
        }
        if ($order === 0) {
            $order = -pg_perf_report_compare_value($a[$key], $b[$key]);
        }
        if ($order === 0) {
            $order = pg_perf_report_compare_value($a['label'], $b['label']);
        }
        if ($order === 0) {
            $order = pg_perf_report_compare_value($a['area'], $b['area']);
        }
        if ($order === 0) {
            // Pages that differ only in case: a fixed order all the same.
            $order = strcmp($a['label'], $b['label']);
        }

        return $order;
    };
}

function pg_perf_report_compare_value($a, $b)
{
    if (is_string($a) || is_string($b)) {
        $order = strcasecmp((string) $a, (string) $b);

        return ($order > 0) - ($order < 0);
    }

    return ($a > $b) - ($a < $b);
}

/**
 * Make MySQL agree with PHP about what time it is.
 *
 * A timestamp column is absolute, but the moment a query asks
 * HOUR(FROM_UNIXTIME(...)) the answer depends on the connection's time_zone.
 * If that disagrees with PHP, every hourly figure is skewed by the difference.
 *
 * init.php sets this on every normal request, so pages served through it are
 * already consistent. install/index.php is the exception: it loads config.php
 * and functions.php directly and never touches init.php, so an upgrade runs
 * with whatever time zone the MySQL server defaults to. The backfill buckets
 * history with SQL date functions while live traffic is bucketed with PHP's
 * date(), and without this call those two would land in different hours —
 * leaving a seam at the offset between them, exactly where old and new data
 * meet.
 *
 * Offsets rather than zone names on purpose: named zones need the MySQL
 * timezone tables populated, which many shared hosts leave empty.
 *
 * Cheap and idempotent; safe to call before anything that buckets by time.
 */
function pg_sync_mysql_timezone()
{
    static $done = false;

    if ($done || !isset(db::$con) || !db::$con) {
        return;
    }

    $done = true;

    pg_site_session_zone_set();
}

/**
 * True when the visitor rollup tables exist.
 *
 * Installs that take a code update without running the database upgrade must
 * keep serving pages, so every rollup write is gated on this. Asked of
 * pg_schema_has(), which answers most requests from its cache file.
 */
function pg_visitor_rollup_ready($recheck = false)
{
    static $cached = null;

    // The installer creates these tables part-way through a request that has
    // already loaded this file. Without a way to re-probe, a "no" cached from
    // earlier in the same request would make the backfill skip itself and
    // report success, which is the sort of failure nobody finds for months.
    // pg_schema_has() keeps a "no" for the request as well, so a recheck
    // makes it forget the table.
    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('visitor_content_hourly');
    }

    $cached = pg_schema_has('visitor_content_hourly');

    return $cached;
}

/**
 * Add one page view to the hourly rollups.
 *
 * Written as INSERT ... ON DUPLICATE KEY UPDATE against a bucket key, the same
 * shape waf_log uses since 2026.2.6: a repeated view does not add a row, it
 * increments a counter. A site serving 200,000 views a day adds one row per
 * (hour, page, item) rather than 200,000 rows, so the reporting queries read
 * thousands of rows where they used to read tens of millions.
 *
 * Failures are swallowed on purpose. Counting a visit must never be the reason
 * a visitor cannot see the page.
 */
function pg_record_visitor_page_view($page_id, $page_name)
{
    if (!pg_visitor_rollup_ready()) {
        return;
    }

    // Leave sessions the backfill has not reached yet alone.
    //
    // visitors.page_views is a running total that keeps climbing after the
    // rollup goes live, and the backfill reads whatever it says when it gets
    // there. A session that started before the cutover and is still browsing
    // would therefore have the same views counted twice: once here, and again
    // when the backfill sums its final page_views. That is what made an hour
    // report 29 views when 25 had happened.
    //
    // Once the cursor is past this session's row the backfill will never look
    // at it again, so counting live from that point is correct and nothing is
    // lost.
    if (pg_visitor_view_awaits_backfill()) {
        return;
    }

    $item      = pg_track_content();
    $item_type = $item['type'];
    $item_id   = (int) $item['id'];

    // Prefer the address the visitor actually used.
    //
    // For a pretty form URL, get_page.php:122 swaps the page name for the form
    // item view page that renders it — a template such as
    // 'blog-cards-no-sidebar'. Recording that would name a page which shows
    // nothing on its own, and would merge every list page sharing the template
    // into one entry. PRETTY_URL_PATH still holds '/blog/<slug>', the address
    // that was requested, so that is what gets recorded.
    if (defined('PRETTY_URL_PATH') && PRETTY_URL_PATH !== '') {
        $page_name = PRETTY_URL_PATH;
    }

    // Bucket with PHP's clock. The backfill synchronises MySQL to the same
    // offset before it runs, so historical and live rows agree on which hour
    // a view belongs to.
    $date = date('Y-m-d');
    $hour = (int) date('G');

    // The path is deliberately not part of the key. Query strings and
    // pagination produce endless variants of the same content, and keying on
    // them would defeat the aggregation exactly when it matters most.
    $bucket_key = sha1($date . '|' . $hour . '|' . (int) $page_id . '|' . $item_type . '|' . $item_id);

    db_q(
        "INSERT INTO visitor_content_hourly
            (bucket_key, stat_date, stat_hour, page_id, page_name, item_type, item_id, views)
         VALUES
            (?, ?, ?, ?,
             ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE views = views + 1",
        array(
            (string) $bucket_key, (string) $date, (int) $hour, (int) $page_id,
            (string) mb_substr((string) $page_name, 0, 100), (string) $item_type, (int) $item_id)
    );

    db_q(
        "INSERT INTO visitor_stats_hourly (stat_date, stat_hour, new_visitors, page_views)
         VALUES (?, ?, 0, 1)
         ON DUPLICATE KEY UPDATE page_views = page_views + 1",
        array((string) $date, (int) $hour)
    );
}

/**
 * Add one new visitor session to the hourly rollup.
 *
 * Called where a row is inserted into `visitors`, so the counter reproduces
 * exactly what the old widget query measured: rows whose start_timestamp falls
 * in this hour.
 */
function pg_record_visitor_session()
{
    if (!pg_visitor_rollup_ready()) {
        return;
    }

    db_q(
        "INSERT INTO visitor_stats_hourly (stat_date, stat_hour, new_visitors, page_views)
         VALUES (?, ?, 1, 0)
         ON DUPLICATE KEY UPDATE new_visitors = new_visitors + 1",
        array((string) date('Y-m-d'), (int) date('G'))
    );
}

/**
 * True when this visitor's row is still waiting to be backfilled.
 *
 * The backfill walks `visitors` by id and reads each session's page_views
 * total. Any view counted live for a session the cursor has not passed yet
 * would be counted a second time when the backfill arrives, because it reads
 * the column's value at that moment, not its value at the cutover.
 *
 * Costs one row read from a single-row table, and only while a backfill is in
 * progress — the usual state is 'done', which returns immediately.
 */
function pg_visitor_view_awaits_backfill()
{
    static $state = null;

    if (empty($_SESSION['software']['visitor_id'])) {
        return false;
    }

    if ($state === null) {
        $state = pg_visitor_backfill_state();
    }

    if ($state === false || !empty($state['done']) || $state['max_id'] <= 0) {
        return false;
    }

    $visitor_id = (int) $_SESSION['software']['visitor_id'];

    return ($visitor_id > (int) $state['cursor'] && $visitor_id <= (int) $state['max_id']);
}

/**
 * Read the backfill's bookkeeping, or an empty state when unavailable.
 */
function pg_visitor_backfill_state($recheck = false)
{
    if (!pg_visitor_rollup_ready($recheck)) {
        return false;
    }

    $row = db_item("SELECT visitor_rollup_max_id, visitor_rollup_cursor, visitor_rollup_done FROM config");

    if (!is_array($row)) {
        return false;
    }

    return array(
        'max_id' => (int) $row['visitor_rollup_max_id'],
        'cursor' => (int) $row['visitor_rollup_cursor'],
        'done'   => ((int) $row['visitor_rollup_done'] === 1),
    );
}

/**
 * Summarise a slice of historical visitor rows into the rollup tables.
 *
 * Reads from `visitors` and writes only to the rollups. Not one row or column
 * of the source table is touched, so every advanced filter in
 * view_visitor_report.php keeps working against the full raw history.
 *
 * Written to be interrupted. This software runs on many server types, and the
 * ones sitting behind IIS FastCGI or an nginx proxy will terminate a long
 * request on their own schedule regardless of PHP's max_execution_time. The
 * position is stored in config after each chunk, so a killed request costs at
 * most one chunk and the next call resumes where this one stopped.
 *
 * Two limits, whichever is reached first:
 *   $budget_seconds  wall clock, so the caller can bound the delay it adds
 *   $chunk           rows per statement, so no single statement runs long
 *
 * @param  int $budget_seconds Time to spend before returning
 * @param  int $chunk          Visitor rows to summarise per statement
 * @return array|false         Progress state, or false when unavailable
 */
function pg_visitor_backfill_step($budget_seconds = 5, $chunk = 20000, $recheck = false)
{
    $state = pg_visitor_backfill_state($recheck);

    if ($state === false || $state['done'] || $state['max_id'] <= 0) {
        return $state;
    }

    // The live writer buckets with PHP's date(); these statements bucket with
    // MySQL's FROM_UNIXTIME(). Both clocks have to read the same, or history
    // and new traffic land in different hours and the join between them shows
    // a seam at the offset between the two.
    pg_sync_mysql_timezone();

    $budget_seconds = max(1, (int) $budget_seconds);
    $chunk          = max(1000, (int) $chunk);
    $deadline       = microtime(true) + $budget_seconds;

    $cursor = $state['cursor'];
    $max_id = $state['max_id'];

    // The site root and the page that serves it are one page recorded under
    // several names: '/', 'index.php', and a legacy 'example.com/'. Left
    // alone they become separate rows that split the home page's traffic
    // between them, and one of them renders as "Homepage" while the other
    // shows the real page name — the same page listed twice.
    //
    // An empty landing_page_name is not one of them: init_tracking() opens
    // the row before the address is resolved, and the name is written only
    // once a page is drawn, so '' is a visit that ended on "Page cannot be
    // found.", a redirect or a page the visitor may not open. Such a row has
    // no page and stays out of the content rollup (the WHERE below).
    $home = db_item("SELECT page_id, page_name FROM page WHERE page_home = 'yes' ORDER BY page_id LIMIT 1");

    $home_aliases    = "'/', 'index.php', 'example.com/'";
    $sql_home_page_id   = '0';
    $sql_home_page_name = "''";

    if (is_array($home) && !empty($home['page_id'])) {
        $home_aliases      .= ", '" . e(trim($home['page_name'])) . "'";
        $sql_home_page_id   = (int) $home['page_id'];
        $sql_home_page_name = "'" . e(trim($home['page_name'])) . "'";
    }

    // Resolved once, used by both the id and the name so a bucket's key and
    // its label can never disagree.
    $sql_page_id   = "CASE WHEN v.landing_page_name IN ($home_aliases) THEN $sql_home_page_id ELSE COALESCE(p.page_id, 0) END";
    $sql_page_name = "CASE WHEN v.landing_page_name IN ($home_aliases) THEN $sql_home_page_name ELSE LEFT(v.landing_page_name, 100) END";

    while ($cursor < $max_id && microtime(true) < $deadline) {

        $upper = min($max_id, $cursor + $chunk);

        // Site-wide hourly totals.
        //
        // page_views is attributed to the hour the session started, because
        // that is the only timestamp a historical row carries — the per-view
        // times were never recorded. Sessions from here on are counted view
        // by view at the moment each view happens, so this approximation
        // applies to history only.
        db_q(
            "INSERT INTO visitor_stats_hourly (stat_date, stat_hour, new_visitors, page_views)
             SELECT
                 DATE(FROM_UNIXTIME(start_timestamp)) AS d,
                 HOUR(FROM_UNIXTIME(start_timestamp)) AS h,
                 COUNT(*),
                 COALESCE(SUM(page_views), 0)
             FROM visitors
             WHERE id > ? AND id <= ?
               AND start_timestamp > 0
             GROUP BY d, h
             ON DUPLICATE KEY UPDATE
                 new_visitors = new_visitors + VALUES(new_visitors),
                 page_views   = page_views   + VALUES(page_views)",
            array((int) $cursor, (int) $upper)
        );

        // Per-content hourly totals.
        //
        // Historical rows resolve to page granularity only. landing_page_name
        // is all that was ever stored, and it holds the host page's name with
        // the item slug already removed, so which product or article was seen
        // is not recoverable from it — that information was never written
        // down. item_type stays empty for these rows and reports fall back to
        // the page name. Rows recorded from now on carry the item.
        //
        // SUM(page_views), not COUNT(*). Both rollup tables have to count the
        // same thing or the dashboard contradicts itself: the tooltip reads
        // the hour's page views from visitor_stats_hourly and the busiest item
        // from this table, and when one counted views while the other counted
        // sessions it printed "29 page views" directly above "home-1 · 1".
        //
        // The whole session's views land on the page it entered through. That
        // over-credits landing pages, but a historical row records no other
        // page, so the alternative is to discard the views entirely. Sessions
        // recorded from here on are counted view by view against the page
        // actually being viewed.
        //
        // The join to `page` is a LEFT JOIN so a landing page that has since
        // been deleted still contributes its traffic, under page_id 0.
        // Grouped in a derived table, then keyed on the outside.
        //
        // Building the bucket key in the same SELECT as the GROUP BY would
        // ask MySQL to prove a SHA1 over four expressions is functionally
        // dependent on those same expressions. Whether it manages that varies
        // by version and by whether ONLY_FULL_GROUP_BY is set. Grouping first
        // and hashing after removes the question: the outer query has no
        // GROUP BY at all.
        @mysqli_query(
            db::$con,
            "INSERT INTO visitor_content_hourly
                 (bucket_key, stat_date, stat_hour, page_id, page_name, item_type, item_id, views)
             SELECT
                 SHA1(CONCAT_WS('|', x.d, x.h, x.pid, '', 0)),
                 x.d, x.h, x.pid, x.pname, '', 0, x.cnt
             FROM (
                 SELECT
                     DATE(FROM_UNIXTIME(v.start_timestamp)) AS d,
                     HOUR(FROM_UNIXTIME(v.start_timestamp)) AS h,
                     $sql_page_id AS pid,
                     $sql_page_name AS pname,
                     COALESCE(SUM(v.page_views), 0) AS cnt
                 FROM visitors v
                 LEFT JOIN page p ON p.page_name = v.landing_page_name
                 WHERE v.id > " . (int) $cursor . " AND v.id <= " . (int) $upper . "
                   AND v.start_timestamp > 0
                   AND v.landing_page_name <> ''
                 GROUP BY d, h, pid, pname
             ) x
             ON DUPLICATE KEY UPDATE views = views + VALUES(views)"
        );

        $cursor = $upper;

        // Record the position after every chunk, not at the end. If this
        // request dies on the next statement the work already done stands.
        db("UPDATE config SET visitor_rollup_cursor = '" . (int) $cursor . "'");
    }

    if ($cursor >= $max_id) {
        db("UPDATE config SET visitor_rollup_done = 1");
    }

    return array(
        'max_id' => $max_id,
        'cursor' => $cursor,
        'done'   => ($cursor >= $max_id),
    );
}

/**
 * True when the article view rollup table exists.
 *
 * Installs that take a code update without running the database upgrade keep
 * writing to the legacy per-view table, so the feature works either way.
 * Mirrors pg_visitor_rollup_ready().
 */
function pg_sfv_stats_ready($recheck = false)
{
    static $cached = null;

    // The installer creates the table part-way through a request that has
    // already loaded this file. Without a way to re-probe, a "no" cached
    // earlier in the same request would make the backfill skip itself and
    // report success.
    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('submitted_form_view_stats');
    }

    $cached = pg_schema_has('submitted_form_view_stats');

    return $cached;
}

/**
 * The folder uploads chosen for a folder really go into.
 *
 * A folder outside the Recycle Bin is kept. None chosen, or one that was
 * deleted: the top folder. A folder in the bin, itself or by a folder above
 * it: the bin's purge deletes its files, so they go into the top folder, or
 * else into the first folder outside the bin on the way it was deleted from,
 * whichever is not more open than the folder was. Pure.
 *
 * @param array $rows      folder_id => folder_parent, folder_access_control_type
 * @param int   $folder_id the chosen folder
 * @param int   $bin_id    the Recycle Bin folder, 0 for none
 * @param array $origins   folder in the bin => the folder it was deleted from
 * @param int   $top_id    the top folder
 * @return int 0 when both are more open
 */
function pg_upload_folder_live($rows, $folder_id, $bin_id, $origins, $top_id)
{
    $folder_id = (int) $folder_id;
    $bin_id = (int) $bin_id;
    $top_id = (int) $top_id;

    if (!isset($rows[$folder_id])) {
        return $top_id;
    }

    if (!pg_folder_in_bin_chain($rows, $folder_id, $bin_id)) {
        return $folder_id;
    }

    // A folder in the bin keeps its own type; one without a type had that of
    // the first typed folder above it, where it was before it was deleted.
    $type = '';
    $origin = $folder_id;
    $visited = array();

    while (($origin > 0) && pg_folder_in_bin_chain($rows, $origin, $bin_id)) {
        if (($origin === $bin_id) || isset($visited[$origin])) {
            $origin = 0;
            break;
        }

        $visited[$origin] = true;

        if ($type === '') {
            $type = (string) $rows[$origin]['folder_access_control_type'];
        }

        $parent = (int) $rows[$origin]['folder_parent'];
        $origin = ($parent === $bin_id) ? (int) ($origins[$origin] ?? 0) : $parent;
    }

    if (!isset($rows[$origin])) {
        $origin = 0;
    }

    if (($type === '') && ($origin > 0)) {
        $type = pg_folder_access_resolve($rows, $origin, $bin_id);
    }

    // A type that cannot be told counts as private.
    $open = array('private' => 0, 'membership' => 1, 'registration' => 2, 'guest' => 3, 'public' => 4);
    $limit = $open[$type] ?? 0;

    foreach (array($top_id, $origin) as $candidate) {
        if (isset($rows[$candidate]) && (($open[pg_folder_access_resolve($rows, $candidate, $bin_id)] ?? 4) <= $limit)) {
            return $candidate;
        }
    }

    return 0;
}

/**
 * The private "Private uploads" folder under the top folder, made on first
 * use: where uploads go when every other folder would be more open than the
 * one chosen for them.
 *
 * @param array $rows   folder_id => folder_parent, folder_access_control_type
 * @param int   $bin_id the Recycle Bin folder, 0 for none
 * @param int   $top_id the top folder
 * @return int 0 when it could not be made
 */
function pg_private_uploads_folder_id($rows, $bin_id, $top_id)
{
    $top_id = (int) $top_id;

    if ($top_id <= 0) {
        return 0;
    }

    // The site's own language, not the visitor's, so there is one folder.
    $name = pg_log_lang(array('string' => 'Private uploads'));

    foreach ((array) db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . $top_id . "' AND folder_name = '" . e($name) . "' AND folder_access_control_type = 'private' ORDER BY folder_id") as $found) {
        if (!pg_folder_in_bin_chain($rows, (int) $found, $bin_id)) {
            return (int) $found;
        }
    }

    $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . $top_id . "'");

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type,
            folder_archived, folder_style, mobile_style_id, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '" . $top_id . "', '" . ($level + 1) . "', '9997', 'private', '0', '0', '0', UNIX_TIMESTAMP(), '" . (defined('USER_ID') ? (int) USER_ID : 0) . "')");
    $made = (int) mysqli_insert_id(db::$con);

    if ($made > 0) {
        log_activity(pg_log_lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), $_SESSION['sessionusername'] ?? '');
    }

    return $made;
}

// Where a screen without a folder picker should file the images and documents it receives.  A file
// row with folder zero is in no folder at all: it never shows up in the file manager or on the files
// screen again, which is what used to happen to everything that arrived through the chat.  A site
// picks the folder in the settings; until then the top folder is used, because that is where people
// look for it.
function pg_default_upload_folder($setting)
{
    static $cached = array();

    // Only the settings we know about; the name goes into a query below.
    $allowed = array('chat_upload_folder_id', 'product_upload_folder_id', 'api_upload_folder_id');

    if (in_array($setting, $allowed, true) == false) {
        return 0;
    }

    if (isset($cached[$setting])) {
        return $cached[$setting];
    }

    $folder_id = 0;

    // the column only exists after the 2026.4.4 upgrade
    if (pg_schema_has('config', $setting)) {
        $folder_id = (int) db_value("SELECT " . $setting . " FROM config");
    }

    // The folder may have been deleted since somebody picked it, or lie in the
    // Recycle Bin, whose purge deletes every file in it.
    $top_id = 0;
    $tree = array('rows' => array(), 'bin' => 0);
    $origins = array();

    if ($folder_id > 0) {
        $tree = pg_folder_access_tree();
    }

    $binned = pg_folder_in_bin_chain($tree['rows'], $folder_id, $tree['bin']);

    if ($binned) {
        foreach ((array) db_items("SELECT item_id, original_parent_id FROM recycle_bin WHERE item_type = 'folder'") as $row) {
            $origins[(int) $row['item_id']] = (int) $row['original_parent_id'];
        }
    }

    if ($binned || !isset($tree['rows'][$folder_id])) {
        $top_id = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    }

    $folder_id = pg_upload_folder_live($tree['rows'], $folder_id, $tree['bin'], $origins, $top_id);

    if ($binned && ($folder_id <= 0)) {
        $folder_id = pg_private_uploads_folder_id($tree['rows'], $tree['bin'], $top_id);
    }

    $cached[$setting] = $folder_id;

    return $folder_id;
}

/**
 * The Recycle Bin folder's id, or 0 when there is no bin.
 *
 * The bin is an ordinary folder row (that is what keeps Clean Up from
 * deleting the files inside it), which means every folder picker on the site
 * would list it and offer to file new content there or grant a user rights
 * over it. It is not a place anybody chooses; it is where deleted things wait.
 * So the pickers hide it - select_folder() and get_acl_folder_tree() drop the
 * row, and dropping it also hides everything below it, because a binned
 * subtree is only reachable through the bin as its parent.
 *
 * The File Manager is the exception and reads the id through its own helper:
 * showing the bin, and what is in it, is the whole point of that screen.
 *
 * Guarded per column: before the 2026.4.4 upgrade there is no bin at all.
 */
function pg_recycle_bin_folder_id($recheck = false)
{
    static $cached = null;

    if (($cached !== null) && !$recheck) {
        return $cached;
    }

    $cached = 0;

    if (!isset(db::$con) || !db::$con) {
        return 0;
    }

    if ($recheck) {
        pg_schema_forget('config');
    }

    if (!pg_schema_has('config', 'recycle_folder_id')) {
        return 0;
    }

    $id = (int) db_value("SELECT recycle_folder_id FROM config");

    // A row that no longer exists is the same as no bin: the folder can have
    // been deleted by hand, and a stale id would hide an unrelated folder the
    // day that id is handed to something else.
    if (($id > 0) && db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . escape($id) . "'")) {
        $cached = $id;
    }

    return $cached;
}

/**
 * The page-list condition for the Recycle Bin's folders (from
 * pg_recycle_bin_folder_ids()). A folder carried into the bin keeps its own
 * folder_archived = 0, so a list of live pages appends "AND NOT IN" and the
 * archive list appends "OR IN"; with no bin it adds nothing.
 *
 * @param array $bin_folder_ids
 * @param bool  $archive        true for the archived-pages list
 * @return string
 */
function pg_pages_bin_sql($bin_folder_ids, $archive)
{
    $ids = array_values(array_unique(array_map('intval', (array) $bin_folder_ids)));

    if (count($ids) == 0) {
        return '';
    }

    $list = implode(', ', $ids);

    return $archive ? ' OR (page.page_folder IN (' . $list . '))' : ' AND (page.page_folder NOT IN (' . $list . '))';
}

/**
 * True when the page table carries the search engine indexing columns.
 *
 * An installation that takes a code update without running the database
 * upgrade keeps the old behaviour: every page is indexable and robots.txt is
 * built the way it always was. Mirrors pg_sfv_stats_ready().
 *
 * Both columns are probed. They are added by one upgrade step, but the step
 * issues two statements, and a half-applied ALTER would otherwise leave the
 * readiness check saying yes to a query that selects a column that is not
 * there.
 */
function pg_page_noindex_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('page');
    }

    $cached = pg_schema_has('page', 'noindex') && pg_schema_has('page', 'nofollow');

    return $cached;
}

/**
 * Has the multi-page designer schema (2026.4.4, upgrade_2026_4_4_multi_page_design)
 * been applied?
 *
 * Probes BOTH halves of the swap — the page-side tree columns and the
 * style-side asset columns — because the upgrade runs five separate ALTERs
 * and a half-applied state must read as "not ready". Same shape as
 * pg_page_noindex_ready(): asked once per request, cached.
 *
 * Code that takes the new files before the upgrade has run keeps working on
 * the old layout (tree on the style, assets on the page); nothing below
 * assumes the new columns without asking here first.
 */
function pg_multi_page_design_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('page');
        pg_schema_forget('style');
    }

    $cached = pg_schema_has('page', 'page_tree_json')
           && pg_schema_has('page', 'page_tree_code')
           && pg_schema_has('style', 'style_custom_css')
           && pg_schema_has('style', 'style_custom_js')
           && pg_schema_has('style', 'style_custom_fonts');

    return $cached;
}

/**
 * SQL expression for "the layout tree that belongs to this page".
 *
 * For use inside a query that already joins `page` and `style` under those
 * exact aliases. On a migrated database the page's own tree wins and the
 * style's is the fallback (pages saved before the swap, or attached to a
 * style but never opened in the new editor); on an un-migrated database the
 * only tree there is lives on the style.
 *
 * Centralised because six readers scan this text with LIKE for
 * `"sharedId":N` — each of them spelling out the fallback by hand is how
 * one of them ends up scanning the wrong column.
 */
function pg_page_tree_sql_expr()
{
    if (pg_multi_page_design_ready()) {
        return "COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json)";
    }
    return "style.style_tree_json";
}

/**
 * The layout tree JSON for a page, with the same fallback as
 * pg_page_tree_sql_expr(). '' when the page has no tree at all.
 */
function pg_page_tree_json($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return '';
    $tree = db_page_value(
        "SELECT " . pg_page_tree_sql_expr() . "
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_id = '" . $page_id . "' LIMIT 1"
    );
    return ($tree === null || $tree === false) ? '' : (string)$tree;
}

/**
 * True when the page table carries the custom JSON-LD column (2026.4.4).
 * Mirrors pg_page_noindex_ready(): code without the upgrade keeps behaving
 * exactly as before, with no screen field and no query that selects it.
 */
function pg_page_custom_jsonld_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('page');
    }

    $cached = pg_schema_has('page', 'custom_jsonld');

    return $cached;
}

/**
 * True when the page table carries the canonical address and the two robots
 * directives (page.canonical_url, page.noarchive, page.max_snippet; 2026.11.0,
 * 11.0.22). All three are probed by name: the step adds them together, and a
 * database that has only some of them shows no field and writes none.
 */
function pg_page_seo_extras_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('page');
    }

    $cached = pg_schema_has('page', 'canonical_url')
           && pg_schema_has('page', 'noarchive')
           && pg_schema_has('page', 'max_snippet');

    return $cached;
}

/**
 * The language og:locale names for a page in the source language: the
 * language the pages are written in (config.translation_source_language),
 * else the panel language, else English. The panel language alone named a
 * Turkish locale for pages written in English when the panel was Turkish.
 *
 * @param string $source config.translation_source_language as resolved
 * @param string $panel  the panel language
 * @return string
 */
function pg_og_locale_language($source, $panel)
{
    $source = trim((string) $source);

    if ($source !== '') {
        return $source;
    }

    $panel = trim((string) $panel);

    return (($panel !== '') && ($panel !== 'undefined')) ? $panel : 'en';
}

/**
 * The og:locale value for the language the pages are written in. A page
 * served in another site language has its own og:locale written by the
 * language pass (pg_tr_render_finalize()).
 *
 * @param string|null $language null reads the site's source language
 */
function pg_og_locale($language = null)
{
    if ($language === null) {
        $language = pg_og_locale_language(
            defined('TRANSLATION_SOURCE_LANGUAGE') ? (string) TRANSLATION_SOURCE_LANGUAGE : '',
            defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : '');
    }

    switch ((string) $language) {
        case 'tr':
            return 'tr_TR';

        default:
            return 'en_US';
    }
}

/**
 * File extensions that can stand as a social share image.
 */
function pg_og_image_extensions()
{
    return array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif');
}

/**
 * Collapse accidental duplicate slashes in a URL's path.
 *
 * Addresses arrive from stored content - a rich-text src, a media field, a
 * settings value - and often carry the editor era they were written in:
 * "http://host//cover.jpg" was measured in the wild as a blog share image.
 * The server happens to forgive it (IIS canonicalizes the request), but the
 * markup we EMIT is an identity - og:image and JSON-LD addresses should have
 * exactly one spelling.
 *
 * Only the path is touched: the scheme's own "//" is kept, and a query
 * string may legitimately carry slashes that mean something to whoever
 * reads it.
 */
function pg_normalize_url_slashes($url)
{
    $url = (string) $url;

    if ($url === '') {
        return '';
    }

    $split = preg_split('/(?=[?#])/', $url, 2);
    $split[0] = preg_replace('#(?<!:)/{2,}#', '/', $split[0]);

    return implode('', $split);
}

/**
 * Turn a relative URL from operator content into an absolute one.
 */
function pg_absolutize_site_url($url)
{
    $url = trim((string) $url);

    if ($url === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $url)) {
        return pg_normalize_url_slashes($url);
    }

    // Scheme-relative: keep the host, borrow the scheme.
    if (mb_substr($url, 0, 2) === '//') {
        return rtrim(URL_SCHEME, ':/') . ':' . $url;
    }

    if (mb_substr($url, 0, 1) === '/') {
        return pg_normalize_url_slashes(URL_SCHEME . HOSTNAME_SETTING . $url);
    }

    return pg_normalize_url_slashes(URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') . $url);
}

/**
 * Build the share-image description for a row from the files table.
 *
 * Returns array(url, width, height, alt). Width and height are 0 when the
 * dimension columns have not been measured (or, on an installation that has
 * not run the 2026.4.4 upgrade, do not exist).
 */
function pg_og_image_from_file_row($file)
{
    if (!is_array($file) || (($file['name'] ?? '') === '')) {
        return null;
    }

    return array(
        'url'    => pg_normalize_url_slashes(URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') . encode_url_path($file['name'])),
        'width'  => (int) ($file['image_width'] ?? 0),
        'height' => (int) ($file['image_height'] ?? 0),
        'alt'    => trim((string) ($file['description'] ?? '')),
        // get_file.php makes resized copies of a raster file, never of a
        // form or comment attachment (personal data).
        'derivatives' => (((int) ($file['attachment'] ?? 0)) !== 1)
            && pg_image_derivative_source_ok(mb_strtolower(pathinfo($file['name'], PATHINFO_EXTENSION))),
    );
}

/**
 * The address and size a share picture goes out at in og:image, the Twitter
 * card and JSON-LD image.
 *
 * A site file wider than 1,440 px is named at its 1,440 px copy (?w=1440,
 * made by get_file.php on the first request) with that copy's width and
 * height: a running site has no upload size cap, and chat apps drop a share
 * picture of several megabytes. Anything else (a typed address, a file
 * get_file.php makes no copies of, an unmeasured or narrower one, an address
 * that already carries a query) goes out as it came. Feeds do not ask: an
 * enclosure's length is the original file's size.
 *
 * @param array|null $image array(url, width, height, alt[, derivatives])
 * @return array|null
 */
function pg_og_image_share_copy($image)
{
    $limit = 1440;

    if (!is_array($image) || empty($image['derivatives'])) {
        return $image;
    }

    $width = (int) ($image['width'] ?? 0);
    $height = (int) ($image['height'] ?? 0);
    $url = (string) ($image['url'] ?? '');

    if (($width <= $limit) || ($height < 1) || ($url === '') || (strpbrk($url, '?#') !== false)) {
        return $image;
    }

    $image['url'] = $url . '?w=' . $limit;
    $image['width'] = $limit;
    $image['height'] = (int) round($height * $limit / $width);

    return $image;
}

/**
 * Share image from a file NAME (products, product groups, settings values).
 *
 * SELECT * rather than a column list on purpose: image_width/image_height were
 * added by a later upgrade, and naming them would error on a database that has
 * not run it. The lookup is by the indexed name column. A name that is not an
 * image type returns nothing - a PDF can be a product attachment but not a
 * share picture. The URL is still built when the files row is missing, because
 * product images resolve through the same public path either way. A picture on
 * another site is shared by its own address, which often names no kind of file
 * (photo-1523?w=800); nothing is fetched, so it has no width or height.
 */
function pg_og_image_from_file_name($file_name)
{
    $file_name = trim((string) $file_name);

    if ($file_name === '') {
        return null;
    }

    $outside = pg_product_picture_outside($file_name);
    $path = ($outside !== '') ? (string) parse_url($outside, PHP_URL_PATH) : $file_name;
    $extension = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));

    if (!in_array($extension, pg_og_image_extensions()) && (($outside === '') || ($extension !== ''))) {
        return null;
    }

    if ($outside !== '') {
        return array('url' => $outside, 'width' => 0, 'height' => 0, 'alt' => '');
    }

    $file = db_item("SELECT * FROM files WHERE name = '" . e($file_name) . "' LIMIT 1");

    if (is_array($file) && (($file['name'] ?? '') !== '')) {
        return pg_og_image_from_file_row($file);
    }

    return array(
        'url'    => pg_normalize_url_slashes(URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') . encode_url_path($file_name)),
        'width'  => 0,
        'height' => 0,
        'alt'    => '',
    );
}

/**
 * Share image from a files.id (the media field of a submitted form).
 */
function pg_og_image_from_file_id($file_id)
{
    $file_id = (int) $file_id;

    if ($file_id <= 0) {
        return null;
    }

    $file = db_item("SELECT * FROM files WHERE id = '" . $file_id . "' LIMIT 1");

    if (!is_array($file) || (($file['name'] ?? '') === '')) {
        return null;
    }

    $extension = mb_strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($extension, pg_og_image_extensions())) {
        return null;
    }

    return pg_og_image_from_file_row($file);
}

/**
 * First <img> address out of a rich-text value that is a web address,
 * absolutized. A picture pasted into the editor is a data: address, and
 * blob: or cid: ones come from copied content: none of them can be a share
 * image, and made relative to the site they would point at nothing.
 */
function pg_first_image_url_from_html($html)
{
    $html = html_entity_decode((string) $html, ENT_QUOTES, 'UTF-8');

    // The tag name ends at white space or a slash, so a custom element whose
    // name starts with img (<img-box>, <imgur-embed>) is not read as one.
    if (!preg_match_all('/<img[\s\/][^>]*src\s*=\s*["\']([^"\']+)/i', $html, $matches)) {
        return '';
    }

    foreach ($matches[1] as $src) {
        $src = trim($src);

        // A scheme other than http(s): "data:", "blob:", "cid:" and the like.
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $src) && !preg_match('#^https?:#i', $src)) {
            continue;
        }

        return pg_absolutize_site_url($src);
    }

    return '';
}

/**
 * The share image of an uploaded file when a visitor who is not signed in
 * may open it (pg_file_open_to_everyone()); null otherwise, so og:image falls
 * back to the default share image instead of carrying an address that answers
 * with the sign-in screen.
 *
 * @param mixed $file_id files.id
 * @return array|null array(url, width, height, alt)
 */
function pg_og_image_from_open_file($file_id)
{
    $file_id = (int) $file_id;

    if ($file_id <= 0) {
        return null;
    }

    if (!pg_file_open_to_everyone($file_id)) {
        return null;
    }

    return pg_og_image_from_file_id($file_id);
}

/**
 * Whether a visitor who is not signed in may open a file: the answer
 * get_file.php gives such a visitor, asked by the places that publish a
 * file's address to everyone (og:image, the feed's enclosure). The folder
 * must be public; a submitted form's upload must also be shown by a public
 * view of its record, classic or designed (includes/record_files.php). A
 * file that cannot be read stays closed.
 *
 * @param mixed $file_id files.id
 * @return bool
 */
function pg_file_open_to_everyone($file_id)
{
    $file_id = (int) $file_id;

    if ($file_id <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    // A folder a deleted note or conversation left behind opens to nobody by
    // its own access, and a file a chat message carries to its two sides
    // alone.
    return pg_record_file_anonymous_access($file_id)
        && !pg_folders_left_ids(array((int) db_value("SELECT folder FROM files WHERE id = '" . $file_id . "'")))
        && ((int) db_value("SELECT id FROM files WHERE id = '" . $file_id . "'" . pg_files_not_chat_sql('files.id')) === $file_id);
}

/**
 * Whether custom_form_pages carries the share image field of a form's record
 * pages (2026.11.0, 11.0.18). Files land before the upgrade runs, so the
 * column is probed before it is read or written.
 */
function pg_record_share_image_setting_ready()
{
    return pg_schema_has('custom_form_pages', 'share_image_field_id');
}

/**
 * The ids of a form's fields with the RSS media role, in the order given
 * (field order): the list a record's pictures are read in, by its feed
 * items, its share image and the image of its JSON-LD alike.
 *
 * @param array $fields The form's fields in field order: id, rss_field
 * @return int[]
 */
function pg_record_media_field_ids($fields)
{
    $ids = array();

    foreach ((is_array($fields) ? $fields : array()) as $field) {
        $id = (int) ($field['id'] ?? 0);

        if (($id > 0) && (($field['rss_field'] ?? '') === 'media') && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * The fields of a form a record page's share image is read from, in order:
 * the chosen share image field (custom_form_pages.share_image_field_id) when
 * it is a file field of the form, read as an upload only; then each field
 * with the RSS media role in field order (pg_record_media_field_ids()),
 * whose value decides (pg_resolve_submitted_form_og_image()). A media field
 * chosen as the share image field comes first and is read once, by the
 * media rule. Nothing else is guessed: without either the default share
 * image applies. The og:image and the record's JSON-LD image are the first
 * picture this list gives. A field for office use only is not read, chosen or
 * not.
 *
 * @param mixed $configured_field_id custom_form_pages.share_image_field_id
 * @param array $fields              The form's fields in field order: id, type, rss_field, office_use_only
 * @return array List of array('id' => int, 'file_only' => bool)
 */
function pg_record_share_image_sources($configured_field_id, $fields)
{
    $configured_field_id = (int) $configured_field_id;
    $configured = 0;
    $fields = pg_form_list_view_search_fields(is_array($fields) ? $fields : array(), false);

    foreach ($fields as $field) {
        if (($configured_field_id > 0) && ((int) ($field['id'] ?? 0) === $configured_field_id) && (($field['type'] ?? '') === 'file upload')) {
            $configured = $configured_field_id;
        }
    }

    $media = pg_record_media_field_ids($fields);
    $sources = array();

    if ($configured > 0) {
        $sources[] = array('id' => $configured, 'file_only' => !in_array($configured, $media, true));
    }

    foreach ($media as $id) {
        if ($id !== $configured) {
            $sources[] = array('id' => $id, 'file_only' => false);
        }
    }

    return $sources;
}

/**
 * Whether a form's record pages always share the default share image: the
 * form has no RSS media field and no share image field (pg_record_share_image_sources()).
 * The record page settings say so.
 *
 * @param mixed $configured_field_id custom_form_pages.share_image_field_id
 * @param array $fields              The form's fields: id, type, rss_field
 * @return bool
 */
function pg_record_share_image_uses_default($configured_field_id, $fields)
{
    return pg_record_share_image_sources($configured_field_id, $fields) === array();
}

/**
 * The form a designed record page's widget shows (its system region config):
 * the custom form's page id by custom_form_page_id, form_page_id or, on old
 * widgets, the page name in source_page, as the widget renderer reads it.
 * 0 when it names none.
 *
 * @param array $cfg shared_components.system_region_config, decoded
 * @return int
 */
function pg_record_widget_form_page_id($cfg)
{
    if (!is_array($cfg)) {
        return 0;
    }

    foreach (array('custom_form_page_id', 'form_page_id') as $key) {
        if ((int) ($cfg[$key] ?? 0) > 0) {
            return (int) $cfg[$key];
        }
    }

    if (!empty($cfg['source_page']) && is_string($cfg['source_page'])) {
        return (int) db_value("SELECT page_id FROM page WHERE page_name = '" . e($cfg['source_page']) . "' LIMIT 1");
    }

    return 0;
}

/**
 * The forms whose record pages always share the default share image
 * (pg_record_share_image_uses_default()): forms shown by a classic form item
 * view page or a designed form item view widget, with no RSS media field and
 * no share image field. Named for the SEO settings card; empty before the
 * 11.0.18 column is there. Forms in the Recycle Bin are left out (there is
 * nothing to fix on them), and same-named forms are told apart as the
 * custom form pickers do (pg_submitted_form_list_labels()).
 *
 * @return array custom form page id => form label, not escaped
 */
function pg_record_forms_sharing_default_image()
{
    if (!pg_record_share_image_setting_ready()) {
        return array();
    }

    $form_page_ids = array();

    foreach ((array) db_items("SELECT DISTINCT custom_form_page_id FROM form_item_view_pages") as $row) {
        $form_page_ids[(int) $row['custom_form_page_id']] = true;
    }

    foreach ((array) db_items(
        "SELECT system_region_config FROM shared_components
        WHERE system_region_config LIKE '%\"regionType\":\"form_item_view\"%'") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);

        if (is_array($cfg) && (($cfg['regionType'] ?? '') === 'form_item_view')) {
            $form_page_ids[pg_record_widget_form_page_id($cfg)] = true;
        }
    }

    unset($form_page_ids[0]);

    $bin_folders = function_exists('pg_recycle_bin_folder_ids') ? array_flip(pg_recycle_bin_folder_ids()) : array();
    $forms = array();

    foreach (array_keys($form_page_ids) as $form_page_id) {
        $form = db_item(
            "SELECT custom_form_pages.form_name, custom_form_pages.share_image_field_id, page.page_name, page.page_folder
            FROM custom_form_pages
            LEFT JOIN page ON page.page_id = custom_form_pages.page_id
            WHERE custom_form_pages.page_id = '" . (int) $form_page_id . "'
            LIMIT 1");

        if (!is_array($form) || isset($bin_folders[(int) $form['page_folder']])) {
            continue;
        }

        $fields = db_items(
            "SELECT id, type, rss_field, office_use_only FROM form_fields
            WHERE page_id = '" . (int) $form_page_id . "'");

        if (pg_record_share_image_uses_default($form['share_image_field_id'], $fields)) {
            $forms[] = array(
                'id' => $form_page_id,
                'form_name' => trim((string) $form['form_name']),
                'page_name' => (string) $form['page_name'],
                'binned' => false);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $labels = array();
    $seen = array();

    foreach (pg_submitted_form_list_labels($forms) as $form) {
        $label = $form['name'];

        // Two forms whose form and page names are both equal get their id.
        if (isset($seen[mb_strtolower($label, 'UTF-8')])) {
            $label .= ' (#' . $form['id'] . ')';
        }

        $seen[mb_strtolower($form['name'], 'UTF-8')] = true;
        $labels[$form['id']] = $label;
    }

    uasort($labels, function ($a, $b) {
        return pg_geo_label_compare($a, $b, true);
    });

    return $labels;
}

/**
 * The forms named in the Default Share Image warning: the first few labels,
 * then how many more, so a site with dozens of form pages does not get a
 * warning as long as the card.
 *
 * @param array $labels pg_record_forms_sharing_default_image()'s answer
 * @param int   $limit  labels written out
 * @return string not escaped
 */
function pg_record_forms_sharing_default_image_text($labels, $limit = 5)
{
    $labels = array_values((array) $labels);
    $text = implode(', ', array_slice($labels, 0, $limit));

    if (count($labels) > $limit) {
        $text .= ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array(count($labels) - $limit)));
    }

    return $text;
}

/**
 * Resolve the share image of a submitted form.
 *
 * The form's share image field comes first: an upload that is an image and
 * open to everyone. Then the RSS media field. The media field is a loose
 * binding: operators point it at a file upload, a plain URL, a rich-text
 * editor or a video field, and only the operator knows which. So the VALUE
 * decides, not the field type:
 *
 *   file upload            -> the file, if its type is an image
 *   http(s) image address  -> used as is
 *   video address          -> nothing (og:image must not carry a video URL)
 *   rich text              -> its first <img>, if it has one
 *
 * Returns array(url, width, height, alt) or null.
 */
function pg_resolve_submitted_form_og_image($custom_form_page_id, $submitted_form_id)
{
    $custom_form_page_id = (int) $custom_form_page_id;
    $submitted_form_id = (int) $submitted_form_id;

    if (($custom_form_page_id <= 0) || ($submitted_form_id <= 0)) {
        return null;
    }

    $fields = db_items(
        "SELECT id, type, rss_field, office_use_only FROM form_fields
        WHERE page_id = '" . $custom_form_page_id . "'
        ORDER BY sort_order ASC, id ASC");

    $configured_field_id = 0;

    if (pg_record_share_image_setting_ready()) {
        $configured_field_id = (int) db_value(
            "SELECT share_image_field_id FROM custom_form_pages
            WHERE page_id = '" . $custom_form_page_id . "'
            LIMIT 1");
    }

    foreach (pg_record_share_image_sources($configured_field_id, $fields) as $source) {
        $media = db_item(
            "SELECT data, file_id FROM form_data
            WHERE (form_id = '" . $submitted_form_id . "') AND (form_field_id = '" . (int) $source['id'] . "')
            LIMIT 1");

        if (!is_array($media)) {
            continue;
        }

        if ((int) ($media['file_id'] ?? 0) > 0) {
            $image = pg_og_image_from_open_file($media['file_id']);

            if ($image !== null) {
                return $image;
            }

            continue;
        }

        // The share image field gives an upload or nothing.
        if ($source['file_only']) {
            continue;
        }

        $data = trim((string) ($media['data'] ?? ''));

        if ($data === '') {
            continue;
        }

        // A bare address: image extension is a picture; a video address is not
        // ours to use, og:image must carry a picture.
        if (preg_match('#^https?://\S+$#i', $data)) {
            $clean_path = (string) parse_url($data, PHP_URL_PATH);
            $extension = mb_strtolower(pathinfo($clean_path, PATHINFO_EXTENSION));

            if (in_array($extension, pg_og_image_extensions())) {
                return array('url' => pg_normalize_url_slashes($data), 'width' => 0, 'height' => 0, 'alt' => '');
            }

            continue;
        }

        // Rich text: the first embedded picture represents the post.
        $first_image = pg_first_image_url_from_html($data);

        if ($first_image !== '') {
            return array('url' => $first_image, 'width' => 0, 'height' => 0, 'alt' => '');
        }
    }

    return null;
}

/**
 * Resolve a settings value that names an image: either a file name from the
 * Files screen or a full address. Used by the default share image and the
 * organization logo.
 */
function pg_resolve_config_image($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    if (preg_match('#^https?://#i', $value)) {
        return array('url' => pg_normalize_url_slashes($value), 'width' => 0, 'height' => 0, 'alt' => '');
    }

    return pg_og_image_from_file_name($value);
}

/**
 * The site-wide fallback share image from Settings.
 */
function pg_og_default_image()
{
    if (!defined('OG_DEFAULT_IMAGE')) {
        return null;
    }

    return pg_resolve_config_image(OG_DEFAULT_IMAGE);
}

/**
 * Whether custom_form_pages carries the Schema author choice (2026.11.0,
 * 11.0.53). Files land before the upgrade runs, so the column is probed
 * before it is read or written.
 */
function pg_blogposting_author_setting_ready()
{
    return pg_schema_has('custom_form_pages', 'schema_author');
}

/**
 * A form's stored Schema author choice, read: 'contact' (the record's linked
 * contact), 'organization' (the site) or 'field' with the form field whose
 * value names the author.
 *
 * custom_form_pages.schema_author holds one word: contact, organization or
 * field:<form_field_id>. Anything else, '' included, reads as contact, so a
 * row older than the column and a choice whose field was deleted keep the
 * output a form had before.
 *
 * @param string|null $stored
 * @return array  'source' => contact|organization|field, 'field_id' => int
 */
function pg_blogposting_author_choice($stored)
{
    $stored = trim((string) $stored);

    if ($stored === 'organization') {
        return array('source' => 'organization', 'field_id' => 0);
    }

    if (preg_match('/^field:([1-9][0-9]*)$/', $stored, $match)) {
        return array('source' => 'field', 'field_id' => (int) $match[1]);
    }

    return array('source' => 'contact', 'field_id' => 0);
}

/**
 * The word custom_form_pages.schema_author stores for a posted choice: the
 * source, with the field id when a field is the source. A field choice
 * without a field, or an unknown source, is stored as contact.
 *
 * @param string     $source   contact | organization | field
 * @param int|string $field_id
 * @return string
 */
function pg_blogposting_author_setting_value($source, $field_id)
{
    $source = (string) $source;
    $field_id = (int) $field_id;

    if ($source === 'organization') {
        return 'organization';
    }

    if (($source === 'field') && ($field_id > 0)) {
        return 'field:' . $field_id;
    }

    return 'contact';
}

/**
 * The author name a record's BlogPosting prints under its form's choice:
 * the chosen field's value when the record filled it (its text, on one
 * line, when the field is rich text), else the contact's name; '' when
 * neither gives one, or when the form names the site, and the caller then
 * writes the site's Organization (pg_blogposting_author_node()).
 *
 * @param string|null $stored        custom_form_pages.schema_author
 * @param string      $contact_name  pg_contact_display_name() of the record's contact
 * @param string      $field_value   form_data.data of the chosen field
 * @return string
 */
function pg_blogposting_author_name_for($stored, $contact_name, $field_value)
{
    $choice = pg_blogposting_author_choice($stored);

    if ($choice['source'] === 'organization') {
        return '';
    }

    if ($choice['source'] === 'field') {
        $value = html_entity_decode(strip_tags((string) $field_value), ENT_QUOTES, 'UTF-8');
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ($value !== '') {
            return $value;
        }
    }

    return trim((string) $contact_name);
}

/**
 * The author node of a BlogPosting: a Person for a name; the site as an
 * Organization, with its address and the home page's Organization @id
 * (pg_organization_jsonld_id()) when the address is known, for none (an
 * anonymous submission still has a responsible publisher, and Google
 * recommends the property); null when the site has no title either.
 *
 * @param string $name       The author's name, may be blank
 * @param string $site_name  The site's title (TITLE)
 * @param string $site_url   The site's root address, may be blank
 * @return array|null
 */
function pg_blogposting_author_node($name, $site_name, $site_url)
{
    $name = trim((string) $name);

    if ($name !== '') {
        return array('@type' => 'Person', 'name' => $name);
    }

    $site_name = trim((string) $site_name);

    if ($site_name === '') {
        return null;
    }

    $node = array('@type' => 'Organization');
    $id = pg_organization_jsonld_id($site_url);

    if ($id !== '') {
        $node['@id'] = $id;
    }

    $node['name'] = $site_name;
    $site_url = trim((string) $site_url);

    if ($site_url !== '') {
        $node['url'] = $site_url;
    }

    return $node;
}

/**
 * The publisher node of an article: the site as an Organization, named by
 * the home page's Organization @id when the home address is known, so a
 * reader joins it to that node; with its logo when one is set. Null when
 * the site has no name.
 *
 * @param string      $site_name  The site's name (pg_jsonld_site_name())
 * @param string      $site_url   The site's home address, may be blank
 * @param string|null $logo_url   The organization logo's address, may be blank
 * @return array|null
 */
function pg_blogposting_publisher_node($site_name, $site_url, $logo_url)
{
    $site_name = trim((string) $site_name);

    if ($site_name === '') {
        return null;
    }

    $node = array('@type' => 'Organization');
    $id = pg_organization_jsonld_id($site_url);

    if ($id !== '') {
        $node['@id'] = $id;
    }

    $node['name'] = $site_name;

    if (trim((string) $logo_url) !== '') {
        $node['logo'] = array('@type' => 'ImageObject', 'url' => (string) $logo_url);
    }

    return $node;
}

/**
 * Who wrote a submitted form, for the BlogPosting author, under its form's
 * Schema author choice (pg_blogposting_author_choice()): a field of the
 * form, the linked contact's name (pg_contact_display_name(),
 * includes/fn/contacts.php), or nothing when the form names the site.
 *
 * The account's login username is never printed: it is half of a
 * credential, and the account that signs a template's sample records (the
 * setup administrator) has no contact. An anonymous submission, or one
 * whose contact has no name, returns nothing, and the caller falls back to
 * naming the site.
 */
function pg_submitted_form_author_name($submitted_form_id)
{
    $submitted_form_id = (int) $submitted_form_id;
    $form = db_item(
        "SELECT page_id, contact_id FROM forms
        WHERE id = '" . $submitted_form_id . "'
        LIMIT 1");

    if (!is_array($form)) {
        return '';
    }

    $stored = '';

    if (pg_blogposting_author_setting_ready()) {
        $stored = (string) db_value(
            "SELECT schema_author FROM custom_form_pages
            WHERE page_id = '" . (int) ($form['page_id'] ?? 0) . "'
            LIMIT 1");
    }

    $choice = pg_blogposting_author_choice($stored);
    $field_value = '';
    $contact_name = '';

    if ($choice['source'] === 'field') {
        // A field for office use only names nobody.
        $field_values = pg_form_list_view_search_fields(db_items(
            "SELECT form_data.data, form_fields.office_use_only
            FROM form_data
            INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
            WHERE (form_data.form_id = '" . $submitted_form_id . "') AND (form_data.form_field_id = '" . $choice['field_id'] . "')
            LIMIT 1"), false);
        $field_value = (string) ($field_values[0]['data'] ?? '');
    }

    $contact_id = ($choice['source'] !== 'organization') ? pg_contact_since_of('forms', $submitted_form_id, (int) ($form['contact_id'] ?? 0)) : 0;

    if ($contact_id > 0) {
        $contact = db_item(
            "SELECT first_name, last_name, nickname FROM contacts
            WHERE id = '" . $contact_id . "'
            LIMIT 1");

        if (is_array($contact)) {
            $contact_name = pg_contact_display_name($contact['first_name'] ?? '', $contact['last_name'] ?? '', $contact['nickname'] ?? '');
        }
    }

    return pg_blogposting_author_name_for($stored, $contact_name, $field_value);
}

/**
 * Whether custom_form_pages carries the schema type of a form's record pages
 * (2026.11.0, 11.0.55). Files land before the upgrade runs, so the column is
 * probed before it is read or written.
 */
function pg_record_schema_type_setting_ready()
{
    return pg_schema_has('custom_form_pages', 'schema_type');
}

/**
 * The schema types a form may give its record pages, as stored.
 * BlogPosting, Article and NewsArticle share the article properties
 * pg_build_blogposting_jsonld() writes; ItemPage describes a record that is
 * not an article (a room, a car, a project) by the page's own properties;
 * 'none' writes no record block, and the page's own JSON-LD is left as its
 * only description.
 *
 * @return array
 */
function pg_record_schema_types()
{
    return array('BlogPosting', 'Article', 'NewsArticle', 'ItemPage', 'none');
}

/**
 * A stored schema type, read: one of the words of pg_record_schema_types()
 * (case-insensitive). Anything else, '' included, reads as BlogPosting, the
 * type every record page had before the setting.
 *
 * @param string|null $stored  custom_form_pages.schema_type
 * @return string
 */
function pg_record_schema_type($stored)
{
    $stored = strtolower(trim((string) $stored));

    foreach (pg_record_schema_types() as $type) {
        if (strtolower($type) === $stored) {
            return $type;
        }
    }

    return 'BlogPosting';
}

/**
 * The schema type the record pages of the form on a page are described
 * with (pg_record_schema_type()); BlogPosting before the 11.0.55 column is
 * there or when the page holds no form.
 *
 * @param int $form_page_id  The custom form's page (forms.page_id)
 * @return string
 */
function pg_form_page_schema_type($form_page_id)
{
    if (((int) $form_page_id <= 0) || !pg_record_schema_type_setting_ready()) {
        return 'BlogPosting';
    }

    return pg_record_schema_type(db_value(
        "SELECT schema_type FROM custom_form_pages
        WHERE page_id = '" . (int) $form_page_id . "'
        LIMIT 1"));
}

/**
 * True when there may be a merchant fact to tell: one the operator typed, or
 * the shipping methods of a shop that ships and typed no shipping rate.
 */
function pg_merchant_jsonld_configured()
{
    return pg_merchant_shipping_from_methods()
        || ((pg_merchant_country() !== '')
            && ((defined('MERCHANT_SHIPPING_RATE') && MERCHANT_SHIPPING_RATE >= 0)
                || (pg_return_period_told() >= 0)));
}

/**
 * Whether the shipping facts are read from the shipping methods: no Standard
 * Shipping Rate is typed, the shop ships, and the structured data is written.
 *
 * @return bool
 */
function pg_merchant_shipping_from_methods()
{
    return defined('MERCHANT_SHIPPING_RATE') && (MERCHANT_SHIPPING_RATE < 0)
        && defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING
        && (!defined('STRUTURED_DATA') || (STRUTURED_DATA == true));
}

/**
 * The offer-level blocks Google's merchant listing reads: shipping cost and
 * delivery time, and the return policy.
 *
 * Both only for shippable products. A digital product has no shipping and its
 * download is not returned by mail - emitting either block on it would be one
 * more piece of markup that says something untrue, which is exactly the class
 * of problem 2026.4.4 removes.
 *
 * A Standard Shipping Rate typed in Settings is told for every product, to
 * the merchant country. Without one the shipping methods answer, for the
 * countries of their zones, where the cost of one piece is certain
 * (pg_shipping_markup()).
 *
 * @param int   $shippable  products.shippable
 * @param int   $product_id
 * @param array $offer      the product's Offer: priceCurrency and availability
 * @return array shippingDetails and hasMerchantReturnPolicy, those there are
 */
function pg_product_merchant_jsonld_parts($shippable, $product_id = 0, array $offer = array())
{
    $parts = array();

    if (((int) $shippable) !== 1) {
        return $parts;
    }

    $country = pg_merchant_country();

    if (((int) $product_id > 0) && isset($offer['priceCurrency']) && pg_merchant_shipping_from_methods()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_markup.php');
        $details = pg_shipping_markup($product_id, $offer, $country);

        if ($details) {
            $parts['shippingDetails'] = $details;
        }
    }

    if ($country === '') {
        return $parts;
    }

    if (defined('MERCHANT_SHIPPING_RATE') && MERCHANT_SHIPPING_RATE >= 0) {
        $parts['shippingDetails'] = array(
            '@type' => 'OfferShippingDetails',
            'shippingRate' => array(
                '@type'    => 'MonetaryAmount',
                'value'    => sprintf('%01.2f', MERCHANT_SHIPPING_RATE / 100),
                'currency' => defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '',
            ),
            'shippingDestination' => array(
                '@type'          => 'DefinedRegion',
                'addressCountry' => $country,
            ),
            'deliveryTime' => array(
                '@type' => 'ShippingDeliveryTime',
                'transitTime' => array(
                    '@type'    => 'QuantitativeValue',
                    'minValue' => defined('MERCHANT_TRANSIT_DAYS_MIN') ? MERCHANT_TRANSIT_DAYS_MIN : 1,
                    'maxValue' => defined('MERCHANT_TRANSIT_DAYS_MAX') ? MERCHANT_TRANSIT_DAYS_MAX : 3,
                    'unitCode' => 'DAY',
                ),
            ),
        );
    }

    $return_days = pg_return_period_told();

    if ($return_days >= 0) {
        $return_policy = array(
            '@type'             => 'MerchantReturnPolicy',
            'applicableCountry' => $country,
        );

        // Zero is an answer, not an omission: returns are not accepted, and
        // saying so is valid markup.
        if ($return_days === 0) {
            $return_policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnNotPermitted';
        } else {
            $return_policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnFiniteReturnWindow';
            $return_policy['merchantReturnDays'] = $return_days;
            $return_policy['returnMethod'] = 'https://schema.org/ReturnByMail';
            $return_policy['returnFees'] = pg_return_fees_told();
        }

        $parts['hasMerchantReturnPolicy'] = $return_policy;
    }

    return $parts;
}

/**
 * The labels of a record's category field (form_fields.rss_field 'category',
 * the first by order that visitors may read), as its feed items name them
 * (pg_sw_feed_categories(): a reference, product or page field by its
 * record's label). An article's
 * articleSection. Empty when the form has no such field or the record holds
 * nothing in it.
 *
 * @param int $form_page_id      The custom form's page (forms.page_id)
 * @param int $submitted_form_id The record (forms.id)
 * @return array
 */
function pg_record_schema_sections($form_page_id, $submitted_form_id)
{
    $form_page_id = (int) $form_page_id;
    $submitted_form_id = (int) $submitted_form_id;

    if (($form_page_id <= 0) || ($submitted_form_id <= 0) || !function_exists('pg_sw_feed_categories')) {
        return array();
    }

    $fields = pg_form_list_view_rss_fields((array) db_items(
        "SELECT id, rss_field, office_use_only FROM form_fields
        WHERE page_id = '" . $form_page_id . "' AND rss_field = 'category'
        ORDER BY sort_order ASC"), 'category');
    $field_id = (int) ($fields[0]['id'] ?? 0);

    if ($field_id <= 0) {
        return array();
    }

    $values = db_items(
        "SELECT data FROM form_data
        WHERE form_id = '" . $submitted_form_id . "' AND form_field_id = '" . $field_id . "'
        ORDER BY id ASC");

    $kinds = pg_coll_field_kinds($form_page_id);
    $spec = isset($kinds[$field_id]) ? $kinds[$field_id] : array();

    return pg_sw_feed_categories(pg_sw_category_values_today($form_page_id, $field_id, array_column((array) $values, 'data')), $spec['kind'] ?? '', function ($code) use ($spec) {
        return pg_reference_told_label($spec, $code);
    });
}

/**
 * A picture of the record's structured data: an ImageObject with its
 * address, and its width and height only when the file row knows both.
 * Null without an address.
 *
 * @param array|null $image array(url, width, height) from the og resolvers
 * @return array|null
 */
function pg_record_schema_image($image)
{
    if (!is_array($image) || (trim((string) ($image['url'] ?? '')) === '')) {
        return null;
    }

    $node = array('@type' => 'ImageObject', 'url' => (string) $image['url']);

    if (((int) ($image['width'] ?? 0) > 0) && ((int) ($image['height'] ?? 0) > 0)) {
        $node['width'] = (int) $image['width'];
        $node['height'] = (int) $image['height'];
    }

    return $node;
}

/**
 * schema.org block for a submitted form shown on a form item view.
 *
 * properties: headline, description, url, image (array from the og resolvers
 * or null), published (unix), modified (unix), author (string, may be blank),
 * language (the language code the page is written in, '' leaves it out),
 * section (the labels of the record's category field,
 * pg_record_schema_sections()), type (the form's schema type,
 * pg_record_schema_type(); BlogPosting when missing).
 *
 * BlogPosting, Article and NewsArticle share the article properties.
 * ItemPage writes only the page's own: name, url, description,
 * primaryImageOfPage and dateModified; no headline, author or publisher.
 */
function pg_build_blogposting_jsonld($properties)
{
    $type = pg_record_schema_type($properties['type'] ?? '');
    $image = pg_record_schema_image($properties['image'] ?? null);

    if ($type === 'ItemPage') {
        $data = array(
            '@context' => 'https://schema.org',
            '@type'    => 'ItemPage',
            'name'     => (string) ($properties['headline'] ?? ''),
            'url'      => (string) ($properties['url'] ?? ''),
        );

        if (trim((string) ($properties['description'] ?? '')) !== '') {
            $data['description'] = trim((string) $properties['description']);
        }

        if ($image !== null) {
            $data['primaryImageOfPage'] = $image;
        }

        if ((int) ($properties['modified'] ?? 0) > 0) {
            $data['dateModified'] = date('c', (int) $properties['modified']);
        }

        return $data;
    }

    $data = array(
        '@context' => 'https://schema.org',
        '@type'    => ($type === 'none') ? 'BlogPosting' : $type,
        'headline' => (string) ($properties['headline'] ?? ''),
        'url'      => (string) ($properties['url'] ?? ''),
        'mainEntityOfPage' => array(
            '@type' => 'WebPage',
            '@id'   => (string) ($properties['url'] ?? ''),
        ),
    );

    if (trim((string) ($properties['description'] ?? '')) !== '') {
        $data['description'] = trim((string) $properties['description']);
    }

    if ($image !== null) {
        $data['image'] = $image;
    }

    $language = trim((string) ($properties['language'] ?? ''));

    if ($language !== '') {
        $data['inLanguage'] = $language;
    }

    $sections = array_values(array_filter(array_map('trim', array_map('strval', (array) ($properties['section'] ?? array()))), 'strlen'));

    if ($sections) {
        $data['articleSection'] = (count($sections) === 1) ? $sections[0] : $sections;
    }

    if ((int) ($properties['published'] ?? 0) > 0) {
        $data['datePublished'] = date('c', (int) $properties['published']);
    }

    if ((int) ($properties['modified'] ?? 0) > 0) {
        $data['dateModified'] = date('c', (int) $properties['modified']);
    }

    // A person when we know one; the site otherwise, at the address and by
    // the @id the home page's Organization gives (pg_build_organization_jsonld()).
    $site_name = pg_jsonld_site_name(defined('TITLE') ? TITLE : '', defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '');
    $home_url = (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') : '';
    $author = pg_blogposting_author_node($properties['author'] ?? '', $site_name, $home_url);

    if ($author !== null) {
        $data['author'] = $author;
    }

    if ($site_name !== '') {
        $logo = defined('ORGANIZATION_LOGO') ? pg_resolve_config_image(ORGANIZATION_LOGO) : null;
        $data['publisher'] = pg_blogposting_publisher_node($site_name, $home_url, $logo['url'] ?? '');
    }

    return $data;
}

/**
 * The site's name in its JSON-LD: the site title, else the host. A title
 * can be saved blank, and an empty name leaves the Organization and WebSite
 * unnamed and drops the home step of a breadcrumb. Pure.
 *
 * @param string|null $title the site title (TITLE)
 * @param string      $host  the site's host (HOSTNAME_SETTING)
 * @return string
 */
function pg_jsonld_site_name($title, $host)
{
    $title = trim((string) $title);

    return ($title !== '') ? $title : trim((string) $host);
}

/**
 * The home page's address and the site's name, as the home page's blocks
 * write them: 'name' (the site title, else the host) and 'url'.
 *
 * @return array
 */
function pg_home_jsonld_identity()
{
    return array(
        'name' => pg_jsonld_site_name(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING),
        'url'  => URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/'),
    );
}

/**
 * The @id of the site's Organization: the home address + #organization; ''
 * when the address is blank. The home page's Organization carries it, and
 * the WebSite block and a record page's site author and publisher name it,
 * so they all describe one node. Pure.
 *
 * @param string $home_url
 * @return string
 */
function pg_organization_jsonld_id($home_url)
{
    $home_url = trim((string) $home_url);

    return ($home_url === '') ? '' : $home_url . '#organization';
}

/**
 * schema.org Organization for the site, from its name, its home address and
 * its logo (pg_resolve_config_image(): url, width, height). The @id
 * (pg_organization_jsonld_id()) is what the WebSite block names as its
 * publisher. The logo is an ImageObject; width and height only when the file
 * row knows them. The phone number is written as the site types it.
 *
 * @param string     $name
 * @param string     $home_url
 * @param array|null $logo
 * @param string     $phone  '' leaves telephone out
 * @return array
 */
function pg_organization_jsonld($name, $home_url, $logo = null, $phone = '')
{
    $data = array(
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        '@id'      => pg_organization_jsonld_id($home_url),
        'name'     => (string) $name,
        'url'      => $home_url,
    );

    if (is_array($logo) && !empty($logo['url'])) {
        $image = array('@type' => 'ImageObject', 'url' => (string) $logo['url']);

        if (((int) ($logo['width'] ?? 0) > 0) && ((int) ($logo['height'] ?? 0) > 0)) {
            $image['width'] = (int) $logo['width'];
            $image['height'] = (int) $logo['height'];
        }

        $data['logo'] = $image;
    }

    if ((string) $phone !== '') {
        $data['telephone'] = (string) $phone;
    }

    return $data;
}

/**
 * schema.org WebSite for the site: its name (search engines take the name
 * they show for a site from this block), its home address, the language its
 * pages are written in and the Organization as publisher, by @id. A page
 * served in another site language gets that language's code from the
 * language pass (pg_tr_render_finalize()).
 *
 * @param string $name
 * @param string $home_url
 * @param string $language  '' leaves inLanguage out
 * @return array
 */
function pg_website_jsonld($name, $home_url, $language)
{
    $data = array(
        '@context' => 'https://schema.org',
        '@type'    => 'WebSite',
        '@id'      => $home_url . '#website',
        'name'     => (string) $name,
        'url'      => $home_url,
    );

    $language = trim((string) $language);

    if ($language !== '') {
        $data['inLanguage'] = $language;
    }

    $data['publisher'] = array('@id' => pg_organization_jsonld_id($home_url));

    return $data;
}

/**
 * schema.org Organization, emitted once on the home page.
 */
function pg_build_organization_jsonld()
{
    $site = pg_home_jsonld_identity();
    $logo = defined('ORGANIZATION_LOGO') ? pg_resolve_config_image(ORGANIZATION_LOGO) : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    return pg_organization_jsonld($site['name'], $site['url'], $logo, pg_organization_phone());
}

/**
 * schema.org WebSite, emitted beside the Organization on the home page.
 */
function pg_build_website_jsonld()
{
    $site = pg_home_jsonld_identity();
    $language = function_exists('pg_tr_source_language') ? pg_tr_source_language() : '';

    return pg_website_jsonld($site['name'], $site['url'], $language);
}

/**
 * schema.org BreadcrumbList from (name, url) pairs, in order.
 */
function pg_build_breadcrumb_jsonld($items)
{
    $elements = array();
    $position = 1;

    foreach ($items as $item) {
        if (trim((string) ($item['name'] ?? '')) === '') {
            continue;
        }

        $elements[] = array(
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => trim((string) $item['name']),
            'item'     => (string) ($item['url'] ?? ''),
        );
    }

    return array(
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $elements,
    );
}

/**
 * Where a page request that arrived on another host name goes when the site
 * redirects to its main host (config.main_host_redirect): the same path and
 * query on $main_host, '' for no redirect. Only a GET or HEAD; never when the
 * request already names the main host (case, a trailing dot and the same
 * port aside), names no host, or names an IP address or localhost (a server
 * reached by address, a local test copy). The path passes
 * pg_safe_redirect_path(), so the answer never leaves for another host.
 *
 * @param bool   $enabled      the site setting
 * @param string $method       the request method
 * @param string $request_host the Host header
 * @param string $main_host    config.hostname (HOSTNAME_SETTING)
 * @param string $request_url  the path and query asked for (REQUEST_URL)
 * @param string $scheme       URL_SCHEME
 * @return string
 */
function pg_main_host_redirect_url($enabled, $method, $request_host, $main_host, $request_url, $scheme)
{
    if (!$enabled || !in_array(strtoupper((string) $method), array('GET', 'HEAD'), true)) {
        return '';
    }

    $normalize = function ($host) {
        $host = strtolower(trim((string) $host));

        // example.com.:443 and example.com. name example.com
        return preg_replace('/\.(?=:\d+$|$)/', '', $host);
    };

    $request = $normalize($request_host);
    $main = $normalize($main_host);

    // A main host without a port is the same host on any port: a proxy that
    // forwards Host with the port (example.com:443) would otherwise get the
    // 301 to example.com on every request and send the visitor round.
    if ((strpos($main, ':') === false) && (preg_replace('/:\d+$/', '', $request) === $main)) {
        return '';
    }

    if (($request === '') || ($main === '') || ($request === $main)
        || !preg_match('/^[a-z0-9.-]+(:\d+)?$/', $main)
    ) {
        return '';
    }

    $request_name = preg_replace('/:\d+$/', '', $request);

    if ((substr($request, 0, 1) === '[') || (filter_var($request_name, FILTER_VALIDATE_IP) !== false)
        || ($request_name === 'localhost') || (substr($request_name, -10) === '.localhost')
    ) {
        return '';
    }

    return (string) $scheme . $main . pg_safe_redirect_path($request_url, '/');
}

/**
 * Whether a page can be the list step of a record page's breadcrumbs:
 * public, not archived, not noindex, named, and not the record page itself.
 * Pure.
 *
 * @param array $candidate      a row of pg_record_list_page()
 * @param int   $record_page_id
 * @return bool
 */
function pg_record_list_page_fits($candidate, $record_page_id)
{
    return !empty($candidate['public']) && empty($candidate['archived']) && empty($candidate['noindex'])
        && ((int) ($candidate['page_id'] ?? 0) > 0) && ((int) $candidate['page_id'] !== (int) $record_page_id)
        && ((string) ($candidate['page_name'] ?? '') !== '');
}

/**
 * The list page a record page belongs to, out of the pages that list its
 * records and link them to it ($candidates, from pg_record_list_page()):
 * the pages that fit (pg_record_list_page_fits()); a page other than the
 * home page first, then one in the site map, then the oldest.
 * Each candidate has page_id, page_name,
 * page_title, page_home, sitemap, noindex, public and archived.
 *
 * A candidate asked about one record also has `shows` and `section`
 * (pg_record_list_page_mark()): one that does not show the record is left
 * out, and the record's own section comes before every other page.
 *
 * @param array $candidates
 * @param int   $record_page_id
 * @return array|null array(name, page_name, home) or null when none fits
 */
function pg_record_list_page_pick($candidates, $record_page_id)
{
    $best = null;

    foreach ((array) $candidates as $candidate) {
        if (!pg_record_list_page_fits($candidate, $record_page_id)
            || (isset($candidate['shows']) && !$candidate['shows'])
        ) {
            continue;
        }

        // Not the home page, then the record's section, then in the site
        // map, then the oldest.
        $candidate['rank'] = array(
            (($candidate['page_home'] ?? '') == 'yes') ? 1 : 0,
            empty($candidate['section']) ? 1 : 0,
            ((int) ($candidate['sitemap'] ?? 0) == 1) ? 0 : 1,
            (int) $candidate['page_id'],
        );

        if (($best === null) || ($candidate['rank'] < $best['rank'])) {
            $best = $candidate;
        }
    }

    if ($best === null) {
        return null;
    }

    $title = trim((string) ($best['page_title'] ?? ''));

    return array(
        'name'      => ($title !== '') ? $title : (string) $best['page_name'],
        'page_name' => (string) $best['page_name'],
        'home'      => (($best['page_home'] ?? '') == 'yes'),
    );
}

/**
 * The filters of a list that name a section: on the form's category field,
 * "is equal to" or "contains", with a fixed value. One that leaves a section
 * out, or takes its value from the address, names none. Pure.
 *
 * @param array  $filters  the list's filters (pg_sw_form_list_filter_sql())
 * @param string $category the name of the form's category field, '' for none
 * @return array
 */
function pg_record_list_section_filters($filters, $category)
{
    $category = mb_strtolower(trim((string) $category), 'UTF-8');
    $found = array();

    if ($category === '') {
        return $found;
    }

    foreach ((array) $filters as $filter) {
        if (is_array($filter)
            && (mb_strtolower(trim((string) ($filter['field'] ?? '')), 'UTF-8') === $category)
            && in_array($filter['operator'] ?? '', array('is equal to', 'contains'), true)
            && ((string) ($filter['value'] ?? '') !== '')
        ) {
            $found[] = $filter;
        }
    }

    return $found;
}

/**
 * Whether a list shows the same records to every visitor on a page opened
 * without a record: public, not filtered by the viewer, and with no filter
 * that reads the record its page shows. Only such a list says something
 * about a record's place on the site, and says the same in a cached page.
 * Pure.
 *
 * @param array $cfg the list's settings
 * @return bool
 */
function pg_record_list_same_for_all($cfg)
{
    if (!pg_sw_form_widget_public($cfg)) {
        return false;
    }

    $filters = (array) ($cfg['filters'] ?? array());

    foreach ($filters as $filter) {
        if (is_array($filter) && (trim((string) ($filter['field'] ?? '')) !== '') && ((string) ($filter['value'] ?? '') === '')
            && in_array($filter['dynamic_value'] ?? '', array('shown record', 'shown record rows'), true)
        ) {
            return false;
        }
    }

    return !pg_sw_filters_compare_viewer($filters);
}

/**
 * How a page stands to one record, from its lists. Each list has `shows`
 * (its filters show the record) and `section`: null when it names no
 * section, else whether that section is the record's.
 *
 * The page is the record's section when a list of that section shows the
 * record and no list on it names another one. A page whose lists name only
 * other sections does not count as showing the record, even when a list of
 * everything beside them (the most read) does. Pure.
 *
 * @param array $lists
 * @return array array(shows => bool, section => bool)
 */
function pg_record_list_page_mark($lists)
{
    $own = false;
    $other = false;
    $any = false;

    foreach ((array) $lists as $list) {
        $section = $list['section'] ?? null;

        if ($section === false) {
            $other = true;
        } elseif (!empty($list['shows'])) {
            $any = true;
            $own = $own || ($section === true);
        }
    }

    return array('shows' => $own || ($any && !$other), 'section' => $own && !$other);
}

/**
 * How the lists of each page stand to one record: page id =>
 * pg_record_list_page_mark(). Two statements for all lists together, beside
 * the form's field names, which a request reads once. Null when the record
 * or an answer cannot be read.
 *
 * @param array $lists          rows of array(cfg, pages: page ids)
 * @param int   $form_id        the record (forms.id)
 * @param int   $record_page_id
 * @return array|null
 */
function pg_record_list_page_marks($lists, $form_id, $record_page_id)
{
    $form_id = (int) $form_id;

    $result = db_q(
        "SELECT forms.page_id,
            (SELECT form_fields.name FROM form_fields
            WHERE (form_fields.page_id = forms.page_id) AND (form_fields.rss_field = 'category')
            ORDER BY form_fields.sort_order ASC LIMIT 1) AS category
        FROM forms
        WHERE forms.id = ?",
        array((string) $form_id));
    $record = $result ? mysqli_fetch_assoc($result) : null;

    if (!$record) {
        return null;
    }

    $form_page_id = (int) $record['page_id'];

    // Whether the record passes a set of filters, as an SQL condition. The
    // filters of the record page are not asked again: it shows the record.
    $passes = function ($filters) use ($form_id, $form_page_id, $record_page_id) {
        $clause = pg_sw_list_record_filter_clause($form_page_id, array('filters' => $filters, 'cancelled_tickets' => true), array(), $record_page_id);

        return $clause['closed'] ? '0' : "EXISTS (SELECT 1 FROM forms
            {$clause['join']}
            WHERE (forms.id = '$form_id') AND (forms.page_id = '$form_page_id') AND (forms.complete = 1)
            {$clause['where']})";
    };

    $columns = array();
    $asked = array();

    foreach ($lists as $i => $list) {
        if ((pg_sw_form_widget_form_page_id($list['cfg']) !== $form_page_id) || !pg_record_list_same_for_all($list['cfg'])) {
            continue;
        }

        $filters = (array) ($list['cfg']['filters'] ?? array());
        $section = pg_record_list_section_filters($filters, $record['category']);

        $asked[$i] = (bool) $section;
        $columns[] = $passes($filters) . " AS shows_$i";

        if ($section) {
            $columns[] = $passes($section) . " AS section_$i";
        }
    }

    if (!$columns) {
        return array();
    }

    $result = db_q('SELECT ' . implode(', ', $columns));
    $answers = $result ? mysqli_fetch_assoc($result) : null;

    if (!$answers) {
        return null;
    }

    $by_page = array();

    foreach ($asked as $i => $names_section) {
        foreach ($lists[$i]['pages'] as $page_id) {
            $by_page[$page_id][] = array(
                'shows'   => ($answers["shows_$i"] == 1),
                'section' => $names_section ? ($answers["section_$i"] == 1) : null,
            );
        }
    }

    return array_map('pg_record_list_page_mark', $by_page);
}

/**
 * The filters and the form of classic form list views, in the shape of a
 * list widget's settings: page id => array(custom_form_page_id,
 * viewer_filter, filters). A filter on a field that was deleted keeps a name
 * no field has, so it closes the list as it does on the page.
 *
 * @param int[] $page_ids
 * @return array
 */
function pg_record_list_classic_settings($page_ids)
{
    if (!$page_ids) {
        return array();
    }

    $settings = array();
    $ids = array_map('strval', array_values($page_ids));

    $result = db_q(
        "SELECT list_view.page_id, list_view.custom_form_page_id, list_view.viewer_filter,
            view_filter.form_field_id, view_filter.standard_field, view_filter.operator, view_filter.value,
            view_filter.dynamic_value, view_filter.dynamic_value_attribute, form_fields.name
        FROM form_list_view_pages AS list_view
        LEFT JOIN form_list_view_filters AS view_filter ON view_filter.page_id = list_view.page_id
        LEFT JOIN form_fields ON (form_fields.id = view_filter.form_field_id) AND (form_fields.page_id = list_view.custom_form_page_id)
        WHERE (list_view.collection = 'a') AND (list_view.page_id IN (" . implode(', ', array_fill(0, count($ids), '?')) . "))",
        $ids);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $page_id = (int) $row['page_id'];

        if (!isset($settings[$page_id])) {
            $settings[$page_id] = array(
                'regionType'          => 'form_list_view',
                'custom_form_page_id' => (int) $row['custom_form_page_id'],
                'viewer_filter'       => (int) $row['viewer_filter'],
                'filters'             => array(),
            );
        }

        $field = (string) $row['standard_field'];

        // A word that is no field a view filters by closes the list, as a
        // field that left the form does; it is never read as a form field's
        // name.
        if (($field !== '') && !in_array($field, pg_form_list_view_field_values(), true)) {
            $field = '#0';
        }

        if (($field === '') && ((int) $row['form_field_id'] > 0)) {
            $field = ((string) $row['name'] !== '') ? (string) $row['name'] : '#' . (int) $row['form_field_id'];
        }

        if ($field !== '') {
            $settings[$page_id]['filters'][] = array(
                'field'                   => $field,
                'operator'                => (string) $row['operator'],
                'value'                   => (string) $row['value'],
                'dynamic_value'           => (string) $row['dynamic_value'],
                'dynamic_value_attribute' => $row['dynamic_value_attribute'],
            );
        }
    }

    return $settings;
}

/**
 * The list page of the records shown on $record_page_id, for the middle step
 * of a record page's breadcrumbs: a classic form list view whose form item
 * view is this page, or a page carrying a list widget whose detail page it
 * is (pg_sw_form_list_types()). Picked by pg_record_list_page_pick(); null
 * when no page lists the records here.
 *
 * With $form_id, the page that lists this record: when several pages other
 * than the home page fit, they are asked whether their own filters show it
 * (pg_record_list_page_marks()), its section before a list of everything,
 * and null when none does. A site with one list is not asked.
 *
 * @param int $record_page_id
 * @param int $form_id the record (forms.id), 0 for the records in general
 * @return array|null
 */
function pg_record_list_page($record_page_id, $form_id = 0)
{
    $record_page_id = (int) $record_page_id;

    if ($record_page_id <= 0) {
        return null;
    }

    $page_ids = array();
    $classic_ids = array();
    $lists = array();

    $result = db_q(
        "SELECT page_id FROM form_list_view_pages
        WHERE (form_item_view_page_id = ?) AND (collection = 'a')",
        array((string) $record_page_id));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $page_ids[(int) $row['page_id']] = true;
        $classic_ids[(int) $row['page_id']] = (int) $row['page_id'];
    }

    // The list widgets that open their records here, each with its pages
    // (pg_sw_widget_pages() names the pages without the widget).
    if (function_exists('pg_sw_form_list_types') && function_exists('pg_sw_widget_page_index')) {
        $types = pg_sw_form_list_types();
        $like = array();

        foreach ($types as $list_type) {
            $like[] = '%"regionType":"' . $list_type . '"%';
        }

        $result = db_q(
            "SELECT id, system_region_config FROM shared_components
            WHERE " . implode(' OR ', array_fill(0, count($like), '(system_region_config LIKE ?)')),
            $like);

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $cfg = json_decode((string) $row['system_region_config'], true);

            if (!is_array($cfg) || !in_array($cfg['regionType'] ?? '', $types, true)
                || ((int) ($cfg['detail_page_id'] ?? 0) !== $record_page_id)
            ) {
                continue;
            }

            $index = pg_sw_widget_page_index();
            $pages = array();

            foreach (pg_sw_pick_widget_pages($index['pages'], $index['by_sid'], array((int) $row['id'])) as $page) {
                $pages[] = (int) $page['page_id'];
                $page_ids[(int) $page['page_id']] = true;
            }

            if ($pages) {
                $lists[] = array('cfg' => $cfg, 'pages' => $pages);
            }
        }
    }

    unset($page_ids[0]);

    if (!$page_ids) {
        return null;
    }

    $sql_noindex = pg_page_noindex_ready() ? 'page.noindex' : "'0'";
    $ids = array_map('strval', array_keys($page_ids));
    $candidates = array();

    $result = db_q(
        "SELECT page.page_id, page.page_name, page.page_title, page.page_home, page.page_folder, page.sitemap,
            $sql_noindex AS noindex, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ")",
        $ids);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $row['public'] = (get_access_control_type($row['page_folder']) == 'public');
        $row['archived'] = ((string) ($row['folder_archived'] ?? '0') === '1');

        if (pg_record_list_page_fits($row, $record_page_id)) {
            $candidates[(int) $row['page_id']] = $row;
        }
    }

    // The home page is never a step of its own, so only the others are
    // worth asking, and only when there is a choice.
    $choice = array_filter($candidates, function ($candidate) {
        return $candidate['page_home'] != 'yes';
    });

    if (((int) $form_id > 0) && (count($choice) > 1) && function_exists('pg_sw_list_record_filter_clause')) {
        foreach (pg_record_list_classic_settings(array_intersect_key($classic_ids, $choice)) as $page_id => $cfg) {
            $lists[] = array('cfg' => $cfg, 'pages' => array($page_id));
        }

        $asked = array();

        foreach ($lists as $list) {
            $list['pages'] = array_values(array_intersect($list['pages'], array_keys($choice)));

            if ($list['pages']) {
                $asked[] = $list;
            }
        }

        $marks = pg_record_list_page_marks($asked, $form_id, $record_page_id);

        if ($marks !== null) {
            $candidates = $choice;

            foreach ($candidates as $page_id => $candidate) {
                $candidates[$page_id] = $candidate + ($marks[$page_id] ?? array('shows' => false, 'section' => false));
            }
        }
    }

    return pg_record_list_page_pick($candidates, $record_page_id);
}

/**
 * JSON-LD as printed inside <script type="application/ld+json">: < > & are
 * written as \u escapes, so no value (a visitor's product question, a record
 * title, a product name) can close the element or open "<!--<script", which
 * keeps the tokenizer inside the script past its </script> and swallows the
 * page up to the next one. Slashes and non-ASCII text stay as they are.
 *
 * @param mixed $data
 * @return string
 */
function pg_jsonld_script_json($data)
{
    return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

/**
 * Wrap operator-authored JSON-LD for output.
 *
 * The stored text is decoded and RE-ENCODED rather than echoed: json_encode
 * escapes the forward slash, so no value the operator typed can form the
 * "</script" sequence and break out of the tag. Text that does not decode -
 * saved before validation existed, or edited outside the software - produces
 * nothing rather than a broken block; the save-time check is where the
 * operator hears about it.
 */
function pg_custom_jsonld_block($raw)
{
    $raw = trim((string) $raw);

    if ($raw === '') {
        return '';
    }

    $decoded = json_decode($raw);

    if ($decoded === null) {
        return '';
    }

    return "\n<!-- Start Custom Structured Data -->\n<script type=\"application/ld+json\">"
        . pg_jsonld_script_json($decoded)
        . "</script>\n<!-- End Custom Structured Data -->";
}

/**
 * Check a page's own JSON-LD before it is stored (page.custom_jsonld).
 *
 * The text is kept as the operator wrote it, trimmed: the output re-encodes
 * it anyway (pg_custom_jsonld_block()) and the editor shows it back with its
 * own line breaks. It has to decode, be an object or a list of objects, and
 * every one of them has to say what it describes: an @type, or an @graph of
 * items that do. Anything else is refused with a reason the screen can
 * name, instead of being stored and then left out of the page.
 *
 * Returns array('ok' => bool, 'value' => string, 'error' => '' | 'size' |
 * 'json' | 'shape' | 'type').
 */
function pg_page_custom_jsonld_check($raw)
{
    $raw = trim((string) $raw);

    if ($raw === '') {
        return array('ok' => true, 'value' => '', 'error' => '');
    }

    $refuse = function ($error) {
        return array('ok' => false, 'value' => '', 'error' => $error);
    };

    if (strlen($raw) > 65535) {
        return $refuse('size');
    }

    $decoded = json_decode($raw);

    if (json_last_error() !== JSON_ERROR_NONE) {
        return $refuse('json');
    }

    if (is_object($decoded)) {
        $items = array($decoded);
    } elseif (is_array($decoded)) {
        $items = $decoded;
    } else {
        return $refuse('shape');
    }

    if (!$items) {
        return $refuse('type');
    }

    foreach ($items as $item) {
        if (!is_object($item)) {
            return $refuse('shape');
        }

        if (!_pg_jsonld_item_typed($item, true)) {
            return $refuse('type');
        }
    }

    return array('ok' => true, 'value' => $raw, 'error' => '');
}

/**
 * Whether one JSON-LD item names its type: a non-empty @type (a word or a
 * list of words), or, at the top only, an @graph of items that do.
 */
function _pg_jsonld_item_typed($item, $top)
{
    $type = isset($item->{'@type'}) ? $item->{'@type'} : null;

    if (is_string($type) && trim($type) !== '') {
        return true;
    }

    if (is_array($type) && $type) {
        foreach ($type as $word) {
            if (!is_string($word) || (trim($word) === '')) {
                return false;
            }
        }

        return true;
    }

    if ($top && isset($item->{'@graph'}) && is_array($item->{'@graph'}) && $item->{'@graph'}) {
        foreach ($item->{'@graph'} as $node) {
            if (!is_object($node) || !_pg_jsonld_item_typed($node, false)) {
                return false;
            }
        }

        return true;
    }

    return false;
}

/**
 * The sentence for a refused page JSON-LD (pg_page_custom_jsonld_check()),
 * naming the page: one save covers every page of a design.
 */
function pg_page_custom_jsonld_message($error, $page_name)
{
    $page_name = ((string) $page_name !== '') ? (string) $page_name : lang('New Page');

    switch ($error) {
        case 'size':
            return lang(array('string' => 'The structured data of {var:1} is too long; it can be at most 64 KB.', 'vars' => array($page_name)));
        case 'shape':
            return lang(array('string' => 'The structured data of {var:1} must be a JSON object or a list of objects.', 'vars' => array($page_name)));
        case 'type':
            return lang(array('string' => 'Every item in the structured data of {var:1} needs an @type.', 'vars' => array($page_name)));
        default:
            return lang(array('string' => 'The structured data of {var:1} is not valid JSON.', 'vars' => array($page_name)));
    }
}

/**
 * Check a page's own canonical address before it is stored (page.canonical_url).
 *
 * Two forms are kept, trimmed, as typed: a full http or https address (on
 * this site or another one, for a page first published elsewhere), or a path
 * on this site starting with a single "/", which keeps pointing at this site
 * after a change of host name. Anything a search engine could read as a
 * relative or scheme-less address is refused, and so are white space, control
 * characters and the characters no address carries unescaped.
 *
 * Returns array('ok' => bool, 'value' => string, 'error' => '' | 'size' |
 * 'chars' | 'scheme').
 */
function pg_page_canonical_url_check($raw)
{
    $refuse = function ($error) {
        return array('ok' => false, 'value' => '', 'error' => $error);
    };

    // An address pasted from a document or a web page brings Unicode white
    // space and invisible characters along (a no-break space at the end, a
    // byte order mark at the start): trimmed at both ends like ASCII space,
    // where trim() alone kept them and the page printed ...%C2%A0. The same
    // set as the designer's live check (_sdCanonicalCheck(), JS \s plus the
    // zero-width ones). Not UTF-8 is not an address.
    $raw = preg_replace('~^[\x00\x09-\x0D\p{Z}\x{FEFF}\x{200B}-\x{200D}\x{2060}]+|[\x00\x09-\x0D\p{Z}\x{FEFF}\x{200B}-\x{200D}\x{2060}]+$~u', '', (string) $raw);

    if ($raw === null) {
        return $refuse('chars');
    }

    if ($raw === '') {
        return array('ok' => true, 'value' => '', 'error' => '');
    }

    if (strlen($raw) > 2000) {
        return $refuse('size');
    }

    // Inside: ASCII space and control characters, the characters no address
    // carries unescaped, and every Unicode separator or format character
    // (no-break and ideographic spaces, line separators, zero-width and
    // direction marks), none of which a visitor can see in the address.
    if (preg_match('~[\x00-\x20\x7F"<>\\\\]|[\p{Z}\p{Cf}]~u', $raw)) {
        return $refuse('chars');
    }

    if ($raw[0] === '/') {
        // "//host/path" is an address on another host without a scheme.
        if ((strlen($raw) > 1) && ($raw[1] === '/')) {
            return $refuse('scheme');
        }

        return array('ok' => true, 'value' => $raw, 'error' => '');
    }

    if (!preg_match('~^https?://~i', $raw)) {
        return $refuse('scheme');
    }

    $host = parse_url($raw, PHP_URL_HOST);

    if (!is_string($host) || ($host === '')) {
        return $refuse('scheme');
    }

    return array('ok' => true, 'value' => $raw, 'error' => '');
}

/**
 * The sentence for a refused canonical address (pg_page_canonical_url_check()),
 * naming the page: one save of the visual designer covers every page of a
 * design.
 */
function pg_page_canonical_url_message($error, $page_name)
{
    $page_name = ((string) $page_name !== '') ? (string) $page_name : lang('New Page');

    switch ($error) {
        case 'size':
            return lang(array('string' => 'The canonical address of {var:1} is too long; it can be at most 2000 characters.', 'vars' => array($page_name)));
        case 'chars':
            return lang(array('string' => 'The canonical address of {var:1} cannot contain spaces, quotation marks or angle brackets.', 'vars' => array($page_name)));
        default:
            return lang(array('string' => 'The canonical address of {var:1} must be a full address starting with http:// or https://, or a path on this site starting with /.', 'vars' => array($page_name)));
    }
}

/**
 * The longest text snippet, in characters, a page may ask for with
 * max-snippet. Search engines show far less; a larger number would only be
 * a roundabout way of writing -1.
 */
function pg_page_max_snippet_limit()
{
    return 10000;
}

/**
 * Check a page's max-snippet value before it is stored (page.max_snippet).
 *
 * Empty means no directive (null): the search engine decides. Otherwise a
 * whole number: -1 for no limit, 0 for no text snippet, or the most
 * characters to show, up to pg_page_max_snippet_limit(). A stored number
 * read back as a string passes the same way.
 *
 * Returns array('ok' => bool, 'value' => int|null, 'error' => '' | 'number').
 */
function pg_page_max_snippet_check($raw)
{
    if (is_int($raw)) {
        $raw = (string) $raw;
    }

    $raw = is_string($raw) ? trim($raw) : (($raw === null) ? '' : false);

    if ($raw === '') {
        return array('ok' => true, 'value' => null, 'error' => '');
    }

    if (($raw === false) || !preg_match('~^(-1|0|[1-9][0-9]{0,4})$~', $raw) || ((int) $raw > pg_page_max_snippet_limit())) {
        return array('ok' => false, 'value' => null, 'error' => 'number');
    }

    return array('ok' => true, 'value' => (int) $raw, 'error' => '');
}

/**
 * The sentence for a refused max-snippet value, naming the page.
 */
function pg_page_max_snippet_message($page_name)
{
    $page_name = ((string) $page_name !== '') ? (string) $page_name : lang('New Page');

    return lang(array('string' => 'The snippet length of {var:1} must be a whole number: -1 for no limit, 0 for no text snippet, or at most {var:2} characters.', 'vars' => array($page_name, pg_page_max_snippet_limit())));
}

/**
 * The address a page's head names as canonical in place of the automatic
 * one, from the stored page.canonical_url: a path on this site is put after
 * $base (scheme and host, URL_SCHEME . HOSTNAME_SETTING), and letters outside
 * ASCII after the host are percent-encoded, the form the automatic address
 * has. '' when the page names none, or when what is stored no longer passes
 * pg_page_canonical_url_check() (written outside the software): the page
 * then keeps the automatic address rather than naming a broken one. On a
 * site in a subfolder a path typed without the folder gets it in front.
 *
 * @param string|null $stored
 * @param string      $base
 * @param string|null $folder the site's folder, PATH when not given
 * @return string unescaped; the caller escapes it for HTML
 */
function pg_page_canonical_href($stored, $base, $folder = null)
{
    $check = pg_page_canonical_url_check($stored);

    if (!$check['ok'] || ($check['value'] === '')) {
        return '';
    }

    $value = $check['value'];

    if ($value[0] === '/') {
        $host_part = rtrim((string) $base, '/');
        $folder = ($folder === null) ? (defined('PATH') ? PATH : '/') : $folder;
        $rest = pg_site_path_in_folder($value, $folder);
    } else {
        // Scheme and host are left as typed: an internationalised host name
        // is not percent-encoded.
        preg_match('~^(https?://[^/?#]*)(.*)$~is', $value, $parts);
        $host_part = $parts[1];
        $rest = $parts[2];
    }

    $rest = preg_replace_callback('~[\x80-\xFF]+~', function ($match) {
        return rawurlencode($match[0]);
    }, $rest);

    return $host_part . $rest;
}

/**
 * The content of a page's robots meta tag, '' for none.
 *
 * A page closed to search engines says only that (noindex, with follow or
 * nofollow): the other directives describe how an indexed page is shown,
 * and a page out of the index shows nothing. Otherwise noarchive and
 * max-snippet are written when the page asks for them, and
 * max-image-preview:large when the site allows large image previews
 * (config.max_image_preview_large); nofollow alone is never written
 * (page-noindex-switch).
 *
 * @param bool            $noindex
 * @param bool            $nofollow
 * @param bool            $noarchive
 * @param int|string|null $max_snippet as stored: null or '' for none
 * @param bool|null       $large_image_preview null reads the site setting
 * @return string
 */
function pg_page_robots_content($noindex, $nofollow, $noarchive, $max_snippet, $large_image_preview = null)
{
    if ($large_image_preview === null) {
        $large_image_preview = defined('MAX_IMAGE_PREVIEW_LARGE') && MAX_IMAGE_PREVIEW_LARGE;
    }

    if ($noindex) {
        return 'noindex, ' . ($nofollow ? 'nofollow' : 'follow');
    }

    $directives = array();

    if ($noarchive) {
        $directives[] = 'noarchive';
    }

    $snippet = pg_page_max_snippet_check($max_snippet);

    if ($snippet['ok'] && ($snippet['value'] !== null)) {
        $directives[] = 'max-snippet:' . $snippet['value'];
    }

    if ($large_image_preview) {
        $directives[] = 'max-image-preview:large';
    }

    return implode(', ', $directives);
}

/**
 * The X-Robots-Tag header a page sends beside its robots tag: only for
 * noindex, so a PDF (?pdf=true) or a page that answers JSON or XML, which
 * carries no tag a crawler reads, stays out of the index as well. The other
 * directives describe how an HTML result is shown and stay in the tag.
 *
 * @param string $robots_content pg_page_robots_content()
 * @return string the header line, '' for none
 */
function pg_page_robots_header($robots_content)
{
    $robots_content = trim((string) $robots_content);

    if (strpos($robots_content, 'noindex') !== 0) {
        return '';
    }

    return 'X-Robots-Tag: ' . $robots_content;
}

/**
 * Where a page's head ends: at the first </head>, or at <body when the
 * design left </head> out (HTML allows it); null when the output has
 * neither (JSON, XML, a fragment), which is no document and gets no title.
 *
 * @param string $content
 * @return int|null
 */
function pg_head_end_offset($content)
{
    $content = (string) $content;
    $end = stripos($content, '</head');

    if ($end === false) {
        $end = preg_match('/<body[\s>]/i', $content, $match, PREG_OFFSET_CAPTURE) ? $match[0][1] : false;
    }

    return ($end === false) ? null : $end;
}

/**
 * The text of the head's <title>, '' when the head has none. A <title>
 * inside the body (an inline drawing's accessible name) is never read.
 *
 * @param string $content
 * @return string as written, not decoded
 */
function pg_head_title_text($content)
{
    $content = (string) $content;
    $end = pg_head_end_offset($content);

    if ($end === null) {
        return '';
    }

    $head = substr($content, 0, $end);

    if (!preg_match('/<title\b[^>]*>(.*?)<\/title\s*>/is', $head, $match)) {
        return '';
    }

    return trim($match[1]);
}

/**
 * Put the page title into the head's <title>. Only the head's element is
 * replaced: the pass that wrote every <title>…</title> of the page also
 * renamed each inline drawing's <title> (an icon's accessible name) after
 * the page, and missed a title the design wrote over several lines. A head
 * without a title gets one before </head>; output with no head is left as
 * it is.
 *
 * @param string $content
 * @param string $title_html the title, already escaped
 * @return string
 */
function pg_head_title_replace($content, $title_html)
{
    $content = (string) $content;
    $element = '<title>' . $title_html . '</title>';
    $end = pg_head_end_offset($content);

    if ($end === null) {
        return $content;
    }

    $head = substr($content, 0, $end);

    if (preg_match('/<title\b[^>]*>.*?<\/title\s*>/is', $head, $match, PREG_OFFSET_CAPTURE)) {
        return substr($content, 0, $match[0][1]) . $element . substr($content, $match[0][1] + strlen($match[0][0]));
    }

    return $head . $element . substr($content, $end);
}

/**
 * The price a Product offer names, in minor units: the offer price everybody
 * gets (get_discounted_product_prices(false)) when it is above 0 and below
 * the product's price, as the page shows it to a visitor who is not signed
 * in; else the product's price. The full price beside a shown offer price
 * is a price mismatch for a merchant listing.
 *
 * @param int|string      $price       products.price
 * @param int|string|null $offer_price the offer price, null for none
 * @return int
 */
function pg_product_jsonld_price_cents($price, $offer_price)
{
    $price = (int) round((float) $price);

    if ($offer_price === null) {
        return $price;
    }

    $offer_price = (int) round((float) $offer_price);

    return (($offer_price > 0) && ($offer_price < $price)) ? $offer_price : $price;
}

/**
 * The schema.org availability of a product: in stock while no inventory is
 * kept or some is left; at none or below none (an oversold product), on back
 * order when it may still be ordered, else out of stock. Both Product
 * builders read it: the classic one gave an oversold product InStock and a
 * back order PreOrder (an item not released yet), the widget's InStock.
 *
 * @param int|string $inventory          products.inventory
 * @param int|string $inventory_quantity products.inventory_quantity
 * @param int|string $backorder          products.backorder
 * @return string
 */
function pg_product_jsonld_availability($inventory, $inventory_quantity, $backorder)
{
    if (((int) $inventory !== 1) || ((int) $inventory_quantity > 0)) {
        return 'https://schema.org/InStock';
    }

    return ((int) $backorder === 1) ? 'https://schema.org/BackOrder' : 'https://schema.org/OutOfStock';
}

/**
 * What a Product offer says of the stock: a running pre-order is PreOrder
 * with its day as availabilityStarts, as the shopping feed gives it
 * (pg_product_feed_google_row()), so a merchant's page and feed agree. Without
 * one, pg_product_jsonld_availability(): a product with stock in hand, or one
 * whose day has come, is no longer on pre-order. A pre-order whose limit is
 * reached cannot be ordered, so it is out of stock, as in the feed.
 *
 * @param array     $product inventory, inventory_quantity, backorder and the
 *                           columns of pg_preorder_select_sql()
 * @param string    $today   Y-m-d
 * @param bool|null $full    null reads pg_preorder_full()
 * @return array availability and, on pre-order, availabilityStarts
 */
function pg_product_jsonld_stock($product, $today, $full = null)
{
    if (($full === null) ? pg_preorder_full($product, $today) : $full) {
        return array('availability' => 'https://schema.org/OutOfStock');
    }

    $date = pg_preorder_active_date($product, $today);

    if ($date !== '') {
        return array('availability' => 'https://schema.org/PreOrder', 'availabilityStarts' => pg_preorder_moment($date));
    }

    return array('availability' => pg_product_jsonld_availability($product['inventory'] ?? 0, $product['inventory_quantity'] ?? 0, $product['backorder'] ?? 0));
}

/**
 * A text of a JSON-LD block as the visitor reads it on this page: on a page
 * drawn in another language its translation, found as the page's own pass
 * finds it (pg_tr_db_text()), which leaves scripts alone; the text itself
 * without one, and in the site's own language. The language's map is the one
 * that pass reads, so a long list costs no statement of its own. Counted as
 * data: no word here decides whether the page may be indexed.
 *
 * @param string $text
 * @param array  $formats text, inline
 * @return string
 */
function pg_jsonld_page_text($text, $formats = array('text', 'inline'))
{
    if ((trim((string) $text) === '') || !pg_tr_active()) {
        return $text;
    }

    pg_tr_load();
    pg_tr_map_load(pg_tr_language());

    $scope = pg_tr_render_scope('data');
    $found = pg_tr_db_text((string) $text, $formats);
    pg_tr_render_scope($scope);

    if ($found === null) {
        return $text;
    }

    return ($found[1] === 'inline') ? trim(html_entity_decode(strip_tags($found[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $found[0];
}

/**
 * A product's name in a JSON-LD block: its title (_pg_product_rss_title())
 * as this page shows it. The stock code that stands in for a missing title
 * is a code and is never translated.
 *
 * @param array $product title, short_description, name
 * @return string
 */
function pg_jsonld_product_name($product)
{
    $title = _pg_product_rss_title($product);

    return (empty($product['title']) && empty($product['short_description'])) ? $title : pg_jsonld_page_text($title);
}

/**
 * The description of a Product block: its meta description, else its full
 * description as text (_pg_product_rss_description(), entities decoded),
 * without tags, in the page's language; '' when the product has neither, and
 * the block then leaves description out rather than state a stand-in text.
 *
 * @param array $product meta_description, full_description
 * @return string
 */
function pg_product_jsonld_description($product)
{
    $product = (array) $product;

    if (!empty($product['meta_description'])) {
        $product['meta_description'] = pg_jsonld_page_text($product['meta_description'], array('text'));
    } elseif (!empty($product['full_description']) && pg_tr_active()) {
        pg_tr_load();
        pg_tr_map_load(pg_tr_language());

        $scope = pg_tr_render_scope('data');
        $product['full_description'] = pg_tr_render_html_value($product['full_description']);
        pg_tr_render_scope($scope);
    }

    $text = _pg_product_rss_description($product);

    return trim(strip_tags($text));
}

/**
 * The image of a Product: its picture, then its gallery, each address once,
 * only files every visitor can open. $public_names lists those file names
 * (null: no check); a picture on another site is in no folder here and goes
 * in by its own address. One address as a string, several as a list, '' for none.
 * Pure.
 *
 * @param array      $file_names   the picture first, then the gallery
 * @param array|null $public_names
 * @param string     $base_url     scheme, host and site path, ending in "/"
 * @param array      $texts        pg_product_picture_key() => alt text: a picture with
 *                                 one is an ImageObject with the text as its caption
 * @return string|array
 */
function pg_product_jsonld_image_value($file_names, $public_names, $base_url, $texts = array())
{
    $open = ($public_names === null) ? null : array_flip(array_map('strval', (array) $public_names));
    $urls = array();

    foreach ((array) $file_names as $file_name) {
        $file_name = trim((string) $file_name);
        $url = pg_product_picture_outside($file_name);

        if ($url === '') {
            if (($file_name === '') || (($open !== null) && !isset($open[$file_name]))) {
                continue;
            }

            $url = pg_normalize_url_slashes(pg_product_picture_url($file_name, $base_url));
        }

        if (($url !== '') && !isset($urls[$url])) {
            $text = $texts ? (string) ($texts[pg_product_picture_key($file_name)] ?? '') : '';
            $urls[$url] = ($text === '') ? $url : array('@type' => 'ImageObject', 'url' => $url, 'caption' => $text);
        }
    }

    if (!$urls) {
        return '';
    }

    $urls = array_values($urls);

    return ((count($urls) === 1) && is_string($urls[0])) ? $urls[0] : $urls;
}

/**
 * The image of a product's Product block (pg_product_jsonld_image_value()):
 * the picture, then the gallery in the order the shop saved
 * (pg_product_more_images()), as the product page and the product feeds give
 * it, only files in a public folder that are no form upload and no placeholder.
 *
 * @param int    $product_id
 * @param string $image_name products.image_name
 * @return string|array
 */
function pg_product_jsonld_images($product_id, $image_name)
{
    $names = array((string) $image_name);

    foreach (pg_product_more_images(array($product_id)) as $gallery) {
        $names = array_merge($names, $gallery);
    }

    $names = array_values(array_unique(array_filter(array_map('trim', $names), 'strlen')));

    if (!$names) {
        return '';
    }

    $public = null;

    if (function_exists('pg_files_public_sql')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

        $public = pg_product_pictures_keep_open($names, pg_product_pictures_given($names));
    }

    return pg_product_jsonld_image_value($names, $public, URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/'),
        pg_shop_picture_texts(array($product_id))[(int) $product_id] ?? array());
}

/**
 * The category of a product's Product block: the trail of groups from the
 * page's group $root_id down to the deepest group holding the product
 * (_pg_catalog_product_group_paths(), as the feeds' product_type), each
 * group's name in the page's language, '' when the product sits in no group
 * under it.
 *
 * @param int $product_id
 * @param int $root_id
 * @return string
 */
function pg_product_jsonld_category($product_id, $root_id)
{
    if (((int) $product_id <= 0) || ((int) $root_id <= 0)) {
        return '';
    }

    pg_widget_load('catalog');
    $paths = _pg_catalog_product_group_paths((int) $root_id, 'pg_jsonld_page_text');

    return isset($paths[(int) $product_id]) ? (string) $paths[(int) $product_id] : '';
}

/**
 * An Offer's priceValidUntil: the end date of the offer that gives the price
 * the block names, when that offer price is the one shown
 * (pg_product_jsonld_price_cents()) and the date is a real one from $today
 * on; '' otherwise, as the product's own price has no end. Pure.
 *
 * @param int|string      $price       products.price
 * @param int|string|null $offer_price the offer price, null for none
 * @param string|null     $offer_end   offers.end_date (Y-m-d) of that offer
 * @param string          $today       Y-m-d
 * @return string
 */
function pg_product_jsonld_price_valid_until($price, $offer_price, $offer_end, $today)
{
    if (($offer_price === null) || ($offer_end === null)
        || (pg_product_jsonld_price_cents($price, $offer_price) === (int) round((float) $price))
    ) {
        return '';
    }

    $offer_end = trim((string) $offer_end);

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $offer_end, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return '';
    }

    return (strcmp($offer_end, (string) $today) >= 0) ? $offer_end : '';
}

/**
 * What a Product offer says of its price: the one everybody gets, the end of
 * the offer that gives it ('' for none) and the currency. For a visitor in a
 * market all three are the market's, as on the page around the block.
 *
 * @param int             $product_id
 * @param int|string      $price       products.price
 * @param int|string|null $offer_price get_discounted_product_prices(false), null for none
 * @param string|null     $offer_end   the end date of that offer
 * @param string          $today       Y-m-d
 * @return array  cents, currency, valid_until
 */
function pg_product_jsonld_price($product_id, $price, $offer_price, $offer_end, $today)
{
    $market = pg_market_visitor_price($product_id, $price, false);

    if ($market === null) {
        return array(
            'cents' => pg_product_jsonld_price_cents($price, $offer_price),
            'currency' => BASE_CURRENCY_CODE,
            'valid_until' => pg_product_jsonld_price_valid_until($price, $offer_price, $offer_end, $today),
        );
    }

    $offers = pg_market_visitor_offers(false);
    $offer = ($market['offer'] === null) ? array() : ($offers[(int) $product_id][$market['offer']] ?? array());
    $reduced = ($market['source'] === 'offer') ? $market['price'] : null;

    return array(
        'cents' => pg_product_jsonld_price_cents($market['list'], $reduced),
        'currency' => pg_order_currency_code(VISITOR_CURRENCY_CODE),
        'valid_until' => pg_product_jsonld_price_valid_until($market['list'], $reduced, $offer['end_date'] ?? null, $today),
    );
}

/**
 * What a product's options mean, as properties of its Product block: color,
 * size, material, pattern, and gender and age group as its audience. Empty
 * where no attribute of the shop has a meaning.
 *
 * @param int $product_id
 * @return array
 */
function pg_product_jsonld_meanings($product_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');

    return pg_product_meanings_jsonld(pg_products_meanings_google(array($product_id))[(int) $product_id] ?? array());
}

/**
 * The content a Product offer's price is for, where the page tells a price
 * per kilo, litre, metre or piece at that price.
 *
 * @param int   $product_id
 * @param array $price      pg_product_jsonld_price()
 * @return array|null pg_unit_price_google()
 */
function pg_product_jsonld_unit_price($product_id, $price)
{
    $product = pg_unit_price_products(array($product_id))[(int) $product_id] ?? null;

    return $product ? pg_unit_price_google($product, $price['cents'], $price['currency']) : null;
}

/**
 * Puts the parts both Product builders share into a Product block: image
 * (a string or a list, left out when ''), category (left out when ''),
 * the offer's priceValidUntil (left out when ''), the content its price is
 * for (pg_product_jsonld_unit_price()) and what the product's options mean
 * (pg_product_jsonld_meanings()). Pure.
 *
 * @param array $data  the Product block
 * @param array $parts image, category, price_valid_until, unit_price, meanings
 * @return array
 */
function pg_product_jsonld_apply_parts($data, $parts)
{
    unset($data['image'], $data['category']);

    if (isset($data['offers']) && is_array($data['offers'])) {
        unset($data['offers']['priceValidUntil']);
    }

    $image = $parts['image'] ?? '';

    if (is_array($image) ? (bool) $image : ((string) $image !== '')) {
        $data['image'] = is_array($image) ? array_values($image) : (string) $image;
    }

    if (trim((string) ($parts['category'] ?? '')) !== '') {
        $data['category'] = trim((string) $parts['category']);
    }

    if (isset($data['offers']) && is_array($data['offers']) && ((string) ($parts['price_valid_until'] ?? '') !== '')) {
        $data['offers']['priceValidUntil'] = (string) $parts['price_valid_until'];
    }

    if (isset($data['offers']) && is_array($data['offers'])) {
        $data['offers'] = pg_unit_price_jsonld_offer($data['offers'], $parts['unit_price'] ?? null);
    }

    return $data + ($parts['meanings'] ?? array());
}

/**
 * A product page's breadcrumb: home, the catalog page that lists the
 * product and opens it here ($list_page, from pg_product_list_page()), the
 * product. A list on the home page is the home step. Empty when no page
 * lists the product: no block then. Pure.
 *
 * @param string     $site_title
 * @param string     $home_url
 * @param array|null $list_page    name, page_name, home
 * @param string     $list_url
 * @param string     $product_name
 * @param string     $product_url
 * @return array (name, url) pairs for pg_build_breadcrumb_jsonld()
 */
function pg_product_breadcrumb_items($site_title, $home_url, $list_page, $list_url, $product_name, $product_url)
{
    if (!is_array($list_page) || (trim((string) $product_name) === '')) {
        return array();
    }

    $items = array(array('name' => (string) $site_title, 'url' => (string) $home_url));

    if (empty($list_page['home'])) {
        $items[] = array('name' => (string) ($list_page['name'] ?? ''), 'url' => (string) $list_url);
    }

    $items[] = array('name' => (string) $product_name, 'url' => (string) $product_url);

    return $items;
}

/**
 * A product page's BreadcrumbList (pg_product_breadcrumb_items()) with the
 * site's home and the list page's address, the list page's title in the
 * page's language; null when no page lists the product ($list_page from
 * pg_product_list_page()).
 *
 * @param array|null $list_page
 * @param string     $product_name as the Product block names it
 * @param string     $product_url
 * @return array|null
 */
function pg_product_breadcrumb_jsonld($list_page, $product_name, $product_url)
{
    $base = URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/');

    if (is_array($list_page)) {
        $list_page['name'] = pg_jsonld_page_text((string) ($list_page['name'] ?? ''));
    }

    $items = pg_product_breadcrumb_items(pg_jsonld_site_name(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING), $base, $list_page,
        is_array($list_page) ? $base . encode_url_path((string) $list_page['page_name']) : '', $product_name, $product_url);

    return $items ? pg_build_breadcrumb_jsonld($items) : null;
}

/**
 * An ItemList of what a list page shows: one ListItem per entry, positions
 * from one in the order given. An entry without an address is left out and
 * an empty name is not written; null when nothing is left.
 *
 * @param array $entries  each array('url' => absolute address, 'name' => text)
 * @return array|null
 */
function pg_item_list_jsonld($entries)
{
    $items = array();

    foreach ((array) $entries as $entry) {
        $url = trim((string) ($entry['url'] ?? ''));

        if ($url === '') {
            continue;
        }

        $item = array('@type' => 'ListItem', 'position' => count($items) + 1, 'url' => $url);
        $name = trim((string) ($entry['name'] ?? ''));

        if ($name !== '') {
            $item['name'] = $name;
        }

        $items[] = $item;
    }

    if (!$items) {
        return null;
    }

    return array(
        '@context'        => 'https://schema.org/',
        '@type'           => 'ItemList',
        'itemListElement' => $items,
    );
}

/**
 * A catalog list's ItemList: the products as the list shows them, each at
 * /<detail page>/<address name>, or at the list page's ?pid= when there is
 * no detail page or the product has no address name. Named by the title
 * (short description, else the stock name) in the page's language
 * (pg_jsonld_product_name()).
 *
 * @param array  $products           rows with id, name, short_description, address_name
 * @param string $base               the site's address with its path ("https://host/")
 * @param string $listing_page_name
 * @param string $detail_page_name   '' for none
 * @return array|null
 */
function pg_catalog_list_jsonld($products, $base, $listing_page_name, $detail_page_name)
{
    $entries = array();

    foreach ((array) $products as $product) {
        $address = trim((string) ($product['address_name'] ?? ''));
        $url = (((string) $detail_page_name !== '') && ($address !== ''))
            ? $base . encode_url_path((string) $detail_page_name) . '/' . encode_url_path($address)
            : $base . encode_url_path((string) $listing_page_name) . '?pid=' . (int) ($product['id'] ?? 0);

        $entries[] = array('url' => $url, 'name' => pg_jsonld_product_name($product));
    }

    return pg_item_list_jsonld($entries);
}

/**
 * The ItemList of a product group shown on a classic catalog detail page:
 * its products at /<detail page>/<address name>, named as the list names
 * them (short description in the page's language, else the stock name). A product without an
 * address name has no page of its own there and is left out. null for none.
 *
 * @param array  $products          rows with name, short_description, address_name
 * @param string $base              the site's address with its path ("https://host/")
 * @param string $detail_page_name  the catalog detail page
 * @return array|null
 */
function pg_catalog_group_list_jsonld($products, $base, $detail_page_name)
{
    $entries = array();

    foreach ((array) $products as $product) {
        $address = trim((string) ($product['address_name'] ?? ''));
        $name = trim((string) ($product['short_description'] ?? ''));

        $entries[] = array(
            'url'  => ($address !== '') ? $base . encode_url_path((string) $detail_page_name) . '/' . encode_url_path($address) : '',
            'name' => ($name !== '') ? pg_jsonld_page_text($name) : (string) ($product['name'] ?? ''),
        );
    }

    return pg_item_list_jsonld($entries);
}

/**
 * A form list's ItemList: the records as the list shows them, each at its
 * record page's address (pg_sw_record_url()), named by its title. null
 * without a record page: a record without an address of its own is no list
 * item.
 *
 * @param array  $records           rows with reference_code, address_name, name
 * @param string $site              scheme and host ("https://host")
 * @param string $base              the site's path ("/")
 * @param string $detail_page_name  the record page, '' for none
 * @param bool   $pretty            the record page answers /<page>/<address name>
 * @return array|null
 */
function pg_form_list_jsonld($records, $site, $base, $detail_page_name, $pretty)
{
    if ((string) $detail_page_name === '') {
        return null;
    }

    $entries = array();

    foreach ((array) $records as $record) {
        $code = trim((string) ($record['reference_code'] ?? ''));

        if ($code === '') {
            continue;
        }

        $entries[] = array(
            'url'  => $site . pg_sw_record_url($detail_page_name, $code, (string) ($record['address_name'] ?? ''), (bool) $pretty, $base),
            'name' => (string) ($record['name'] ?? ''),
        );
    }

    return pg_item_list_jsonld($entries);
}

/**
 * What a list widget showed on this request, kept for the page's ItemList:
 * pass $shown to file it (the first drawing of a widget wins), nothing to
 * read it back. null for a widget that showed nothing or was not drawn.
 *
 * @param int        $widget_id
 * @param array|null $shown
 * @return array|null
 */
function pg_jsonld_list_shown($widget_id, $shown = null)
{
    static $lists = array();
    $widget_id = (int) $widget_id;

    if ($widget_id <= 0) {
        return null;
    }

    if (is_array($shown) && !isset($lists[$widget_id])) {
        $lists[$widget_id] = $shown;
    }

    return $lists[$widget_id] ?? null;
}

/**
 * The catalog page whose products open on the product page $detail_page_id:
 * a page with a Catalog widget whose detail page it is (or which picked none
 * while it is the site's catalog detail page, pg_sw_auto_catalog_detail_page()),
 * or a classic catalog page that names it. Picked as a record's list page is
 * (pg_record_list_page_pick()), with 'root', the group the list starts
 * from; null when no page lists products here.
 *
 * @param int $detail_page_id
 * @return array|null name, page_name, home, root
 */
function pg_product_list_page($detail_page_id)
{
    $detail_page_id = (int) $detail_page_id;

    if ($detail_page_id <= 0) {
        return null;
    }

    $roots = array();

    foreach ((array) db_items("SELECT page_id, product_group_id FROM catalog_pages
        WHERE catalog_detail_page_id = '" . $detail_page_id . "'") as $row) {
        $roots[(int) $row['page_id']] = (int) $row['product_group_id'];
    }

    if (function_exists('pg_sw_widget_pages')) {
        $auto = function_exists('pg_sw_auto_catalog_detail_page') ? pg_sw_auto_catalog_detail_page() : null;
        $auto_here = is_array($auto) && ((int) $auto['page_id'] === $detail_page_id);
        $root_of = array();

        $opens_here = function ($cfg) use ($detail_page_id, $auto_here) {
            $target = (int) ($cfg['detail_page_id'] ?? 0);
            return ($target === $detail_page_id) || (($target <= 0) && $auto_here);
        };

        foreach (pg_sw_widget_pages('catalog_listing', $opens_here) as $row) {
            if (!isset($root_of[(int) $row['page_id']])) {
                $listing = _pg_find_system_widget_on_page((int) $row['page_id'], 'catalog_listing');
                $root_of[(int) $row['page_id']] = is_array($listing) ? (int) $listing['product_group_id'] : 0;
            }

            $roots[(int) $row['page_id']] = $root_of[(int) $row['page_id']];
        }
    }

    unset($roots[0]);

    if (!$roots) {
        return null;
    }

    $sql_noindex = pg_page_noindex_ready() ? 'page.noindex' : "'0'";
    $candidates = array();

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_name, page.page_title, page.page_home, page.page_folder, page.sitemap,
            $sql_noindex AS noindex, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_id IN (" . implode(', ', array_map('intval', array_keys($roots))) . ")") as $row) {
        $row['public'] = (get_access_control_type($row['page_folder']) == 'public');
        $row['archived'] = ((string) ($row['folder_archived'] ?? '0') === '1');
        $candidates[] = $row;
    }

    $picked = pg_record_list_page_pick($candidates, $detail_page_id);

    if ($picked === null) {
        return null;
    }

    $picked['root'] = 0;

    foreach ($candidates as $candidate) {
        if ((string) $candidate['page_name'] === $picked['page_name']) {
            $picked['root'] = (int) $roots[(int) $candidate['page_id']];
            break;
        }
    }

    return $picked;
}

/**
 * The page number a classic list's canonical address names: a whole number
 * above 1, else 0 for none. "2abc" compared above 1 and was written into the
 * canonical as it was typed.
 *
 * @param mixed $value the address value
 * @return int
 */
function pg_canonical_page_number($value)
{
    if (!is_string($value)) {
        return 0;
    }

    $value = trim($value);

    if (!preg_match('/^[0-9]{1,9}$/', $value)) {
        return 0;
    }

    $number = (int) $value;

    return ($number > 1) ? $number : 0;
}

/**
 * The page's own address, kept while its head names another address as
 * canonical (page.canonical_url): get_page_content() sets it for the page it
 * draws, '' when the canonical link is the page's own. The language pass
 * (pg_tr_render_finalize()) reads the canonical link to find the page it
 * draws, for its alternates and its index verdict, and asks here first.
 *
 * @param string|null $address the address to keep; null only reads it
 * @return string
 */
function pg_page_own_url($address = null)
{
    static $own = '';

    if ($address !== null) {
        $own = (string) $address;
    }

    return $own;
}

/**
 * Write the rules into the operator's own catch-all group.
 *
 * Returns the rewritten robots.txt text, or FALSE when the operator's text has
 * no "User-agent: *" group to write into.
 *
 * Opening a second "User-agent: *" group instead would be correct by the
 * specification - RFC 9309 says a crawler MUST combine the groups that match
 * the same token, and Google documents the same behaviour - but a parser that
 * stops at the first matching group would then read ours and miss every rule
 * the operator wrote. On a site whose additional content is "Disallow: /" that
 * is the difference between closed and open.
 */
function pg_merge_robots_rules_into_catch_all($additional_robots_content, $rules)
{
    if (($additional_robots_content == '') || (count($rules) == 0)) {
        return FALSE;
    }

    $lines = preg_split('/\r\n|\r|\n/', $additional_robots_content);

    $catch_all_line = -1;

    // Find the operator's catch-all group.
    foreach ($lines as $index => $line) {
        if (preg_match('/^\s*user-agent\s*:\s*\*\s*(#.*)?$/i', $line)) {
            $catch_all_line = $index;
            break;
        }
    }

    if ($catch_all_line == -1) {
        return FALSE;
    }

    // One group can be introduced by several User-agent lines at once, and
    // neither a blank line nor a comment ends it. The rules go after the last of
    // those lines: written in between, they would sit in the middle of the
    // group's own declaration.
    $insert_after = $catch_all_line;

    for ($index = $catch_all_line + 1; $index < count($lines); $index++) {
        $line = trim($lines[$index]);

        if (($line == '') || (mb_substr($line, 0, 1) == '#')) {
            continue;
        }

        if (preg_match('/^user-agent\s*:/i', $line)) {
            $insert_after = $index;
            continue;
        }

        break;
    }

    array_splice($lines, $insert_after + 1, 0, $rules);

    return implode("\r\n", $lines);
}

/**
 * True while the legacy per-view table is still present.
 *
 * It is renamed rather than dropped when the backfill finishes, so this stays
 * false-safe on installs that have already retired it.
 */
function pg_sfv_legacy_table_exists($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if ($recheck) {
        pg_schema_forget('submitted_form_views');
    }

    $cached = pg_schema_has('submitted_form_views');

    return $cached;
}

/**
 * Add one article view to the daily rollup.
 *
 * The table this replaces held one row per view. On a site serving 200,000
 * views a day it had reached eight million rows and 1.1 GB -- 73% of the entire
 * database, 946 MB of it index. It was MyISAM, so every article view took an
 * exclusive lock on the whole table while four B-trees were updated, none of
 * which fit in key_buffer_size, and every other request touching the table
 * queued behind it.
 *
 * Rows here are keyed by (article, page, day), so a piece read 50,000 times in
 * a day adds one row and increments a counter. The table grows with the
 * calendar, not with traffic.
 *
 * This is not the counter readers see. submitted_form_info.number_of_views is a
 * running total maintained separately by the caller and is left alone.
 *
 * @return bool True when the rollup handled it, false to fall back to legacy
 */
function pg_sfv_record_view($submitted_form_id, $page_id)
{
    if (!pg_sfv_stats_ready()) {
        return false;
    }

    // CURDATE() reads MySQL's clock. init.php sets the session time zone from
    // PHP on every request, so the live writer and the backfill -- which
    // buckets with DATE(FROM_UNIXTIME(...)) -- agree on where a day starts.
    db_q(
        "INSERT INTO submitted_form_view_stats (submitted_form_id, page_id, view_date, views)
         VALUES (?, ?, CURDATE(), 1)
         ON DUPLICATE KEY UPDATE views = views + 1",
        array((int) $submitted_form_id, (int) $page_id)
    );

    return true;
}

/**
 * Count one view of a record shown on a page built in the visual editor.
 *
 * The designed record page's twin of the counting block in
 * get_form_item_view.php: the running total in
 * submitted_form_info.number_of_views and the day's row in
 * submitted_form_view_stats, both per (record, page). get_page.php calls it
 * once the page has been sent, for the record the form_item_view widget
 * registered (pg_sw_record_view_seen()).
 *
 * submitted_form_info has no unique key, so two first views arriving at once
 * could each find no row and insert one. The first-insert path therefore takes
 * a named lock, updates again under it and inserts only if that still matched
 * nothing. A lock that times out ('0': another request is inserting) drops this
 * one view rather than risk a second row. A server without a lock service
 * (the query fails or returns NULL, as on Galera/PXC) inserts unlocked, like
 * the legacy page: a rare duplicate row is read correctly by the MAX()
 * readers, while skipping would leave the record without a counter for good.
 *
 * Every statement goes through @mysqli_query, never db(): db() turns a failed
 * query into an error screen, and a lock wait or deadlock on a busy record's
 * counter must not replace the page a visitor has already received.
 */
function pg_sfv_count_view($submitted_form_id, $page_id)
{
    $submitted_form_id = (int) $submitted_form_id;
    $page_id           = (int) $page_id;

    if ($submitted_form_id <= 0 || $page_id <= 0 || !isset(db::$con) || !db::$con) {
        return;
    }

    pg_sfv_record_view($submitted_form_id, $page_id);

    $update = "UPDATE submitted_form_info
               SET number_of_views = number_of_views + 1
               WHERE submitted_form_id = ?
                 AND page_id = ?";
    $ids = array((string) $submitted_form_id, (string) $page_id);

    if (!db_q($update, $ids)) {
        return;
    }

    if (mysqli_affected_rows(db::$con) === 0) {
        // Under 64 characters whatever the ids; no database prefix, which
        // could push it over the limit and make every call fail.
        $lock = array('pg_sfi_' . $submitted_form_id . '_' . $page_id);
        $insert = "INSERT INTO submitted_form_info (submitted_form_id, page_id, number_of_views)
                   VALUES (?, ?, 1)";
        $result = db_q("SELECT GET_LOCK(?, 1)", $lock);
        $row = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;
        $lock_state = ($row && $row[0] !== null) ? (string) $row[0] : null;

        if ($lock_state === '1') {
            if (db_q($update, $ids) && mysqli_affected_rows(db::$con) === 0) {
                db_q($insert, $ids);
            }

            db_q("SELECT RELEASE_LOCK(?)", $lock);
        } elseif ($lock_state === null) {
            // No lock service: insert unlocked (legacy behaviour).
            db_q($insert, $ids);
        }
        // '0': the lock timed out while another request holds it; drop this view.
    }

    pg_sfv_sweep_sampled();
}

/**
 * Now and then, drop daily view rows older than six months.
 *
 * The same rule and sample as the legacy record page, so a site whose record
 * pages are all designed keeps the table bounded too. Only the rollup table:
 * the old per-view table is read by the backfill and is never swept here.
 */
function pg_sfv_sweep_sampled()
{
    if (mt_rand(1, 500) !== 1 || !pg_sfv_stats_ready()) {
        return;
    }

    @mysqli_query(db::$con, "DELETE FROM submitted_form_view_stats WHERE view_date < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)");
}

/**
 * Remove view history for a deleted article or page.
 *
 * Clears both tables while the legacy one is still around. Clearing only the
 * rollup would let the backfill resurrect a deleted article's counts the next
 * time it passed over those days.
 *
 * @param string $column Either 'submitted_form_id' or 'page_id'
 * @param int    $id     Row to clear
 */
function pg_sfv_delete_views($column, $id)
{
    $column = ($column === 'page_id') ? 'page_id' : 'submitted_form_id';
    $id     = (int) $id;

    if (pg_sfv_stats_ready()) {
        db("DELETE FROM submitted_form_view_stats WHERE $column = '$id'");
    }

    if (pg_sfv_legacy_table_exists()) {
        db("DELETE FROM submitted_form_views WHERE $column = '$id'");
    }
}

/**
 * Read the article view backfill's bookkeeping, or false when unavailable.
 */
function pg_sfv_backfill_state($recheck = false)
{
    if (!pg_sfv_stats_ready($recheck)) {
        return false;
    }

    $row = db_item("SELECT sfv_rollup_cutover, sfv_rollup_cursor, sfv_rollup_done FROM config");

    if (!is_array($row)) {
        return false;
    }

    return array(
        'cutover' => (int) $row['sfv_rollup_cutover'],
        'cursor'  => (int) $row['sfv_rollup_cursor'],
        'done'    => ((int) $row['sfv_rollup_done'] === 1),
    );
}

/**
 * Summarise a slice of legacy per-view rows into the daily rollup.
 *
 * Reads from submitted_form_views and writes only to the rollup. The source is
 * left untouched so it can be inspected, and renamed rather than dropped, until
 * the results have been trusted for a release.
 *
 * Written to be interrupted, for the same reason pg_visitor_backfill_step() is:
 * servers behind IIS FastCGI or an nginx proxy end a long request on their own
 * schedule regardless of PHP's max_execution_time, and install/index.php writes
 * the version number only after the upgrade function returns.
 *
 * @param  int  $budget_seconds Wall clock to spend before returning
 * @return array|false          Progress state, or false when unavailable
 */
function pg_sfv_backfill_step($budget_seconds = 3, $recheck = false)
{
    $state = pg_sfv_backfill_state($recheck);

    if ($state === false || $state['done'] || $state['cutover'] <= 0) {
        return $state;
    }

    // Nothing left to read once the legacy table has been retired.
    if (!pg_sfv_legacy_table_exists($recheck)) {
        db("UPDATE config SET sfv_rollup_done = 1");
        $state['done'] = true;

        return $state;
    }

    // The live writer buckets with CURDATE(), this one with
    // DATE(FROM_UNIXTIME(...)). Both clocks have to read the same, or history
    // and new traffic land on different days and the two meet at a seam.
    pg_sync_mysql_timezone();

    $budget_seconds = max(1, (int) $budget_seconds);
    $deadline       = microtime(true) + $budget_seconds;

    $cursor  = $state['cursor'];
    $cutover = $state['cutover'];

    while ($cursor < $cutover && microtime(true) < $deadline) {

        // One calendar day per statement.
        //
        // The legacy table has no primary key -- all four of its indexes are
        // non-unique -- so there is no id to walk the way the visitor backfill
        // does. `timestamp` is indexed, and a day is both a natural bound and
        // exactly the bucket being written, so a chunk maps to one row per
        // (article, page).
        //
        // strtotime() rather than +86400: a day is not always 86,400 seconds
        // long, and a DST boundary would otherwise split one date across two
        // chunks.
        $upper = min($cutover, strtotime('+1 day', $cursor));

        if ($upper <= $cursor) {
            break;
        }

        if (!pg_sfv_backfill_chunk($cursor, $upper)) {
            // Another request counted this day, or the database refused it:
            // the next call reads the cursor again.
            $state = pg_sfv_backfill_state();

            return ($state === false) ? false : $state;
        }

        $cursor = $upper;
    }

    if ($cursor >= $cutover) {
        db("UPDATE config SET sfv_rollup_done = 1");
    }

    return array(
        'cutover' => $cutover,
        'cursor'  => $cursor,
        'done'    => ($cursor >= $cutover),
    );
}

/**
 * Count one day of the legacy views and move the cursor past it, both or
 * neither: a request killed between the two would count the day again, and so
 * would a second request that read the same cursor.
 *
 * The counts go first. config is MyISAM on a site older than 2026.4.8 and
 * takes no part in the transaction, so its cursor must not move before they
 * are written.
 *
 * @param  int  $cursor where the day begins, as config holds it
 * @param  int  $upper  where it ends
 * @return bool false when nothing was counted
 */
function pg_sfv_backfill_chunk($cursor, $upper)
{
    db("START TRANSACTION");

    try {
        // Grouped in a derived table, then inserted. Computing DATE() in a
        // GROUP BY SELECT asks MySQL to prove the expression is functionally
        // dependent on its own inputs, which it does inconsistently across
        // versions under ONLY_FULL_GROUP_BY.
        //
        // += rather than = because the final chunk is a partial day that the
        // live writer has already written rows for.
        $counted = db_q(
            "INSERT INTO submitted_form_view_stats (submitted_form_id, page_id, view_date, views)
             SELECT sid, pid, d, c FROM (
                 SELECT
                     submitted_form_id              AS sid,
                     page_id                        AS pid,
                     DATE(FROM_UNIXTIME(timestamp)) AS d,
                     COUNT(*)                       AS c
                 FROM submitted_form_views
                 WHERE timestamp >= ? AND timestamp < ?
                 GROUP BY sid, pid, d
             ) x
             ON DUPLICATE KEY UPDATE views = views + VALUES(views)",
            array((int) $cursor, (int) $upper)
        );

        // Recorded after every chunk, not at the end. A request killed by a
        // server timeout costs one day of work, not the whole run.
        $moved = $counted
            && db_q("UPDATE config SET sfv_rollup_cursor = ? WHERE sfv_rollup_cursor = ?", array((int) $upper, (int) $cursor))
            && ((int) db_value("SELECT ROW_COUNT()") > 0);
    } catch (Throwable $e) {
        // The upgrade runner throws on a failed statement. A lost connection
        // refuses the rollback too, and has done it by itself.
        try {
            db("ROLLBACK");
        } catch (Throwable $lost) {
            unset($lost);
        }

        throw $e;
    }

    db($moved ? "COMMIT" : "ROLLBACK");

    return $moved;
}

/**
 * Turn rollup rows into display labels and links.
 *
 * Rows store what was viewed as a type and a primary key, so the title is
 * looked up here rather than copied into every historical row. Resolution is
 * batched: one query per item type for the whole result set, not one per row.
 *
 * A row whose item no longer exists keeps its page name, so deleting a product
 * does not erase the traffic it once had.
 *
 * A row marked 'deleted' (its page row is gone) is labelled as a deleted
 * page with no link, never as the home page its empty name would suggest.
 *
 * @param  array $rows Rows carrying item_type, item_id and page_name, optionally deleted
 * @return array       Same rows with 'label' and 'url' filled in, and
 *                     'product_code' on a product that has one
 */
function pg_visitor_label_content_rows($rows)
{
    if (empty($rows) || !is_array($rows)) {
        return array();
    }

    // Collect the ids to look up, grouped by type.
    $wanted = array();
    foreach ($rows as $row) {
        $type = isset($row['item_type']) ? (string) $row['item_type'] : '';
        $id   = isset($row['item_id']) ? (int) $row['item_id'] : 0;
        if ($type !== '' && $id > 0) {
            $wanted[$type][$id] = $id;
        }
    }

    // One query per type. A product's name is its short_description and `name`
    // its code (pg_product_store_name()); a product group's name is `name`.
    //
    // address_name / reference_code come along because the link needs them:
    // the recorded page name is the template that displayed the item, so on
    // its own it points at a page that cannot show anything without the
    // item's own segment.
    $sources = array(
        'product'       => "SELECT id, name AS label, short_description, address_name, '' AS reference_code, 0 AS form_page_id FROM products WHERE id IN (%s)",
        'product_group' => "SELECT id, CASE WHEN name <> '' THEN name ELSE short_description END AS label, address_name, '' AS reference_code, 0 AS form_page_id FROM product_groups WHERE id IN (%s)",
        'form'          => "SELECT id, address_name AS label, address_name, reference_code, page_id AS form_page_id FROM forms WHERE id IN (%s)",
    );

    $items          = array();
    $form_page_ids  = array();

    foreach ($wanted as $type => $ids) {
        if (!isset($sources[$type]) || empty($ids)) {
            continue;
        }

        $id_list = implode(',', array_map('intval', $ids));
        $result  = @mysqli_query(db::$con, sprintf($sources[$type], $id_list));

        if (!$result) {
            continue;
        }

        while ($r = @mysqli_fetch_assoc($result)) {
            $items[$type . ':' . (int) $r['id']] = array(
                'label'          => trim(($type === 'product') ? pg_product_store_name($r['short_description'], $r['label']) : (string) $r['label']),
                'code'           => ($type === 'product') ? trim((string) $r['label']) : '',
                'address_name'   => trim((string) $r['address_name']),
                'reference_code' => trim((string) $r['reference_code']),
                'form_page_id'   => (int) $r['form_page_id'],
            );

            if ($type === 'form' && (int) $r['form_page_id'] > 0) {
                $form_page_ids[(int) $r['form_page_id']] = (int) $r['form_page_id'];
            }
        }
    }

    // A submitted form has two possible addresses and the custom form's own
    // settings decide which one works. With pretty URLs on it is reached
    // through the LIST view page plus its address name (/blog/some-article);
    // with them off, through the ITEM view page plus a reference code
    // (/blog-post?r=P8TDKZMZGV). Building only the second shape, or neither,
    // produces a link to a bare item view page that has no article to show.
    //
    // Both branches mirror get_form_list_view.php:1406-1411.
    $form_routes = array();

    if (!empty($form_page_ids)) {

        $page_list = implode(',', array_map('intval', $form_page_ids));

        // Pretty URLs need the setting AND a title field, because the address
        // name is derived from that field. Same two conditions
        // check_if_pretty_urls_are_enabled() applies, asked once for all
        // forms in the result rather than once per row.
        $result = @mysqli_query(
            db::$con,
            "SELECT
                 cfp.page_id,
                 cfp.pretty_urls,
                 (SELECT COUNT(*) FROM form_fields ff
                   WHERE ff.page_id = cfp.page_id AND ff.rss_field = 'title') AS title_fields
             FROM custom_form_pages cfp
             WHERE cfp.page_id IN ($page_list)"
        );

        if ($result) {
            while ($r = @mysqli_fetch_assoc($result)) {
                $form_routes[(int) $r['page_id']] = array(
                    'pretty'    => ((int) $r['pretty_urls'] === 1 && (int) $r['title_fields'] > 0),
                    'list_page' => '',
                );
            }
        }

        // The list view page that publishes this custom form. Collection 'a'
        // is the default the router itself assumes (get_page.php:114).
        $result = @mysqli_query(
            db::$con,
            "SELECT flv.custom_form_page_id, p.page_name
             FROM form_list_view_pages flv
             LEFT JOIN page p ON p.page_id = flv.page_id
             WHERE flv.custom_form_page_id IN ($page_list)
               AND flv.collection = 'a'"
        );

        if ($result) {
            while ($r = @mysqli_fetch_assoc($result)) {
                $pid = (int) $r['custom_form_page_id'];
                if (!isset($form_routes[$pid])) {
                    $form_routes[$pid] = array('pretty' => false, 'list_page' => '');
                }
                $form_routes[$pid]['list_page'] = trim((string) $r['page_name']);
            }
        }
    }

    $base = (defined('URL_SCHEME') ? URL_SCHEME : '')
        . (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
        . (defined('PATH') ? PATH : '/');

    foreach ($rows as $key => $row) {
        $type      = isset($row['item_type']) ? (string) $row['item_type'] : '';
        $id        = isset($row['item_id']) ? (int) $row['item_id'] : 0;
        $page_name = isset($row['page_name']) ? trim((string) $row['page_name']) : '';
        $item      = ($type !== '' && $id > 0 && isset($items[$type . ':' . $id])) ? $items[$type . ':' . $id] : null;

        $label = ($item && $item['label'] !== '') ? $item['label'] : '';

        // Fall back to the page. Historical rows have no item because the item
        // was never recorded, and a deleted product leaves the same gap.
        if ($label === '') {
            $label = ($page_name === '' || $page_name === '/') ? lang('Homepage') : pg_row_own_name($page_name, $row['page_id'] ?? 0);
        }

        // Default: the page itself. Correct for anything that is not an item
        // — listings, the home page, ordinary content pages.
        $url = $base . encode_url_path($page_name);

        if ($item) {
            if ($type === 'form') {
                $route = isset($form_routes[$item['form_page_id']]) ? $form_routes[$item['form_page_id']] : null;

                if ($route && $route['pretty'] && $route['list_page'] !== '' && $item['address_name'] !== '') {
                    $url = $base . encode_url_path($route['list_page']) . '/' . encode_url_path($item['address_name']);
                } elseif ($item['reference_code'] !== '') {
                    // The recorded page name is already the item view page,
                    // which is exactly what this form of the link needs.
                    $url = $base . encode_url_path($page_name) . '?r=' . rawurlencode($item['reference_code']);
                }

            } elseif ($item['address_name'] !== '') {
                // Catalog items hang off whichever page displayed them, and
                // that is the page recorded on the row.
                $url = $base . encode_url_path($page_name) . '/' . encode_url_path($item['address_name']);
            }
        }

        // A caller that knows the page row is gone says so: its empty name
        // is not the home page's, and there is nothing left to link to.
        if (!empty($row['deleted'])) {
            $label = lang('Deleted page');
            $url   = '';
        }

        $rows[$key]['label'] = $label;
        $rows[$key]['url']   = $url;

        if ($item && ($item['code'] !== '')) {
            $rows[$key]['product_code'] = $item['code'];
        }
    }

    return $rows;
}

/**
 * What a sum of visitor_content_hourly groups by instead of the recorded
 * page name: checksums of the name as its collation compares it, so names
 * that differ in case, accents or a space at the end stay one group. A name
 * in the grouping is up to 400 bytes a row of the temporary table, which then
 * leaves memory; the name is read from a row of the group. Pure.
 *
 * @param bool $of_a_page true where the page and the item are grouped by
 *                        too: one checksum then tells a page's few names
 *                        apart, where two keep the names of a whole site
 *                        apart
 * @param string $column the column of the name
 * @return string  SQL, one column or two
 */
function pg_visitor_name_group_sql($of_a_page = false, $column = 'page_name')
{
    $name = 'WEIGHT_STRING(RTRIM(' . $column . '))';

    return 'CRC32(' . $name . ')' . ($of_a_page ? '' : ', CRC32(REVERSE(' . $name . '))');
}

/**
 * The views of some days added up by what was shown, by numbers alone: page,
 * item and the checksums of the item's type and of the name as it was
 * recorded. A sum by name groups these few rows by pg_visitor_name_group_sql()
 * instead of working the collation out for every hour of every page, and a
 * type left as text in this grouping costs MySQL three times the read. Pure.
 *
 * @param string $where the condition on visitor_content_hourly
 * @return string SQL of a derived table: first_id, a row of the group;
 *                part_views
 */
function pg_visitor_content_parts_sql($where)
{
    return "(SELECT MIN(id) AS first_id, SUM(views) AS part_views
             FROM visitor_content_hourly
             WHERE " . $where . "
             GROUP BY page_id, item_id, CRC32(item_type), CRC32(page_name))";
}

/**
 * Most viewed content over a date range.
 *
 * Reads the hourly rollup, so the cost is set by how much distinct content the
 * range covers, not by how many people visited. This is the query that used to
 * group several million raw visitor rows on a computed expression.
 *
 * @param string $start_date Y-m-d
 * @param string $end_date   Y-m-d
 * @param int    $limit
 * @param string $told       pg_visitor_records_told_sql(), so the rows left
 *                           out take no place in the limit
 * @return array pg_visitor_label_content_rows() rows
 */
function pg_visitor_top_content($start_date, $end_date, $limit = 5, $told = '')
{
    if (!pg_visitor_rollup_ready()) {
        return array();
    }

    $limit  = max(1, (int) $limit);
    $result = db_q(
        "SELECT first_row.page_id, first_row.page_name, first_row.item_type, first_row.item_id, ranked.total_views AS views
         FROM (
             SELECT MIN(part.first_id) AS first_id, SUM(part.part_views) AS total_views, named.page_id AS a_page, named.item_type AS a_type, named.item_id AS an_item
             FROM " . pg_visitor_content_parts_sql("stat_date >= ? AND stat_date <= ?" . $told) . " AS part
             INNER JOIN visitor_content_hourly AS named ON named.id = part.first_id
             GROUP BY named.page_id, named.item_type, named.item_id, " . pg_visitor_name_group_sql(true, 'named.page_name') . "
             ORDER BY total_views DESC, a_page ASC, a_type ASC, an_item ASC, first_id ASC
             LIMIT ?
         ) AS ranked
         INNER JOIN visitor_content_hourly AS first_row ON first_row.id = ranked.first_id
         ORDER BY ranked.total_views DESC, first_row.page_id ASC, first_row.item_type ASC, first_row.item_id ASC, first_row.page_name ASC",
        array((string) $start_date, (string) $end_date, (int) $limit)
    );

    $rows = array();

    if ($result) {
        while ($r = @mysqli_fetch_assoc($result)) {
            $r['views'] = (int) $r['views'];
            $rows[]     = $r;
        }
    }

    return pg_visitor_label_content_rows($rows);
}

/**
 * Busiest content in each hour of a single day, indexed 0-23.
 *
 * Written as a join against a grouped maximum rather than a window function,
 * which MySQL only gained in 8.0 and this software still supports 5.5 upward.
 * The inner aggregate is answered from idx_date_hour; the outer select returns
 * at most 24 rows.
 *
 * @param string $date Y-m-d
 * @param string $told pg_visitor_records_told_sql(): an hour names its busiest
 *                     content among the rows it keeps
 * @return array hour => array('name', 'cnt'), null for an hour without views
 */
function pg_visitor_top_content_by_hour($date, $told)
{
    $hours = array_fill(0, 24, null);

    if (!pg_visitor_rollup_ready()) {
        return $hours;
    }

    $date = (string) $date;

    // Ties are broken in PHP rather than with a GROUP BY on the outer query.
    // Selecting ungrouped columns alongside a GROUP BY is rejected outright
    // under ONLY_FULL_GROUP_BY, which MySQL 5.7 turned on by default, and the
    // widget would fail on any reasonably current server. The inner aggregate
    // is unaffected: it groups and aggregates nothing else.
    $result = db_q(
        "SELECT c.stat_hour, c.page_id, c.page_name, c.item_type, c.item_id, c.views
         FROM visitor_content_hourly c
         INNER JOIN (
             SELECT stat_hour, MAX(views) AS top_views
             FROM visitor_content_hourly
             WHERE stat_date = ?" . $told . "
             GROUP BY stat_hour
         ) m ON m.stat_hour = c.stat_hour AND m.top_views = c.views
         WHERE c.stat_date = ?" . $told . "
         ORDER BY c.stat_hour, c.id",
        array($date, $date)
    );

    if (!$result) {
        return $hours;
    }

    $rows = array();

    while ($r = @mysqli_fetch_assoc($result)) {
        $hour = (int) $r['stat_hour'];

        // First row wins; the rest of a tied hour is discarded.
        if (isset($rows[$hour])) {
            continue;
        }

        $rows[$hour] = array(
            'page_id'   => $r['page_id'],
            'page_name' => $r['page_name'],
            'item_type' => $r['item_type'],
            'item_id'   => $r['item_id'],
            'views'     => (int) $r['views'],
        );
    }

    foreach (pg_visitor_label_content_rows($rows) as $hour => $row) {
        $hours[(int) $hour] = array('name' => $row['label'], 'cnt' => $row['views']);
    }

    return $hours;
}

/**
 * Visitor and page-view totals for a date range, keyed by date then hour.
 *
 * Replaces GROUP BY HOUR(FROM_UNIXTIME(start_timestamp)) over the raw table.
 * A year of traffic is 8,760 rows here whatever the traffic was.
 */
function pg_visitor_stats_range($start_date, $end_date)
{
    $out = array();

    if (!pg_visitor_rollup_ready()) {
        return $out;
    }

    $result = db_q(
        "SELECT stat_date, stat_hour, new_visitors, page_views
         FROM visitor_stats_hourly
         WHERE stat_date >= ? AND stat_date <= ?",
        array((string) $start_date, (string) $end_date)
    );

    if (!$result) {
        return $out;
    }

    while ($r = @mysqli_fetch_assoc($result)) {
        $out[$r['stat_date']][(int) $r['stat_hour']] = array(
            'visitors'   => (int) $r['new_visitors'],
            'page_views' => (int) $r['page_views'],
        );
    }

    return $out;
}

/**
 * True when the request comes from an automated client rather than a person.
 *
 * The "bots are not recorded" rule, shared by the visitor row
 * (init_tracking()) and the record view counters: a bot the firewall marked
 * (IS_BOT); without that mark (firewall off, allow-listed address, excluded
 * path) any user agent class other than human; and other Pinegrap
 * installations, which the firewall treats as ordinary clients so they are
 * never blocked (waf_is_pinegrap_client(); the bot policy never marks them
 * with IS_BOT). Not cached: called once per counted page.
 */
function pg_request_is_automated()
{
    if (defined('IS_BOT') && IS_BOT) {
        return true;
    }

    if (!defined('IS_BOT') && function_exists('waf_classify_bot')) {
        $class = waf_classify_bot(isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '');

        if ($class['class'] !== 'human') {
            return true;
        }
    }

    return function_exists('waf_is_pinegrap_client') && waf_is_pinegrap_client();
}

/**
 * Whether this is a HEAD request: a link checker (a mail gateway, an uptime
 * monitor), often under a browser's name, asks whether the address answers
 * and gets no page, so it is no visit and no page view. Pure.
 *
 * @param array $server $_SERVER
 * @return bool
 */
function pg_request_is_head(array $server)
{
    return isset($server['REQUEST_METHOD'])
        && is_string($server['REQUEST_METHOD'])
        && (strtoupper($server['REQUEST_METHOD']) === 'HEAD');
}

/**
 * Whether this request is the panel's own preview of a page: the File
 * Manager's preview pane and Quick look load the page with pg_preview=1.
 * Such a draw opens no visitor record and counts no page view, or an operator
 * looking through pages would raise their views and SEO impact (#5218).
 *
 * The marker counts only for a signed-in panel user; a visitor who adds it is
 * counted as usual. The query string also keeps the page cache out of it, so
 * no beacon counts it either.
 *
 * Pure: no query.
 *
 * @param  array $get        request parameters ($_GET)
 * @param  bool  $signed_in  a panel user is signed in
 * @return bool
 */
function pg_request_is_panel_preview(array $get, $signed_in)
{
    return ($signed_in === true)
        && isset($get['pg_preview'])
        && is_string($get['pg_preview'])
        && ($get['pg_preview'] === '1');
}

/**
 * Whether this request is a page framed by a pop-up (Auto Dialogs):
 * software.show_auto_dialog() in frontend.src.js adds pg_popup=1 to a
 * same-site address before it frames it. Such a draw opens no visitor record
 * and counts no page view: the pop-up's own shown / closed / taken counts say
 * how often it was seen, and every visitor shown it would otherwise add a
 * view to a page they never went to (#13226).
 *
 * The marker counts only inside a frame: a browser that sends
 * Sec-Fetch-Dest must send "iframe", so the address copied out of a pop-up
 * and opened in a tab is counted as usual. A browser without the header is
 * taken at its marker. The query string also keeps the page cache out of it,
 * so no beacon counts it either.
 *
 * Pure: no query.
 *
 * @param  array $get     request parameters ($_GET)
 * @param  array $server  request headers ($_SERVER)
 * @return bool
 */
function pg_request_is_popup_frame(array $get, array $server)
{
    if (!isset($get['pg_popup']) || !is_string($get['pg_popup']) || ($get['pg_popup'] !== '1')) {
        return false;
    }

    if (!isset($server['HTTP_SEC_FETCH_DEST'])) {
        return true;
    }

    return is_string($server['HTTP_SEC_FETCH_DEST'])
        && (strtolower(trim($server['HTTP_SEC_FETCH_DEST'])) === 'iframe');
}

/**
 * The search engines a referring host is recognised by, in the order they
 * are tried: host pattern (matched on the lower-cased host without a
 * trailing dot), the name stored in visitors.referring_search_engine and the
 * query parameter that carries the search terms. Pure.
 *
 * The names are values of the column's ENUM: a new engine is appended to it
 * by a schema step and listed in pg_visitor_search_engines_added() until
 * every site has run that step.
 *
 * @return array list of array('pattern' => regex, 'name' => string, 'key' => string)
 */
function pg_visitor_search_engines()
{
    return array(
        // Google by host: every country domain (google.com.tr, google.de),
        // with or without www.
        array('pattern' => '/(^|\.)google\./', 'name' => 'Google', 'key' => 'q'),
        array('pattern' => '/(^|\.)bing\.com$/', 'name' => 'Bing', 'key' => 'q'),
        array('pattern' => '/(^|\.)(yandex\.[a-z.]+|ya\.ru)$/', 'name' => 'Yandex', 'key' => 'text'),
        array('pattern' => '/(^|\.)duckduckgo\.com$/', 'name' => 'DuckDuckGo', 'key' => 'q'),
        array('pattern' => '/(^|\.)ecosia\.org$/', 'name' => 'Ecosia', 'key' => 'q'),
        array('pattern' => '/^search\.brave\.com$/', 'name' => 'Brave Search', 'key' => 'q'),
        array('pattern' => '/(^|\.)qwant\.com$/', 'name' => 'Qwant', 'key' => 'q'),
        array('pattern' => '/(^|\.)startpage\.(com|nl)$/', 'name' => 'Startpage', 'key' => 'query'),
        array('pattern' => '/(^|\.)baidu\.com$/', 'name' => 'Baidu', 'key' => 'wd'),
        array('pattern' => '/^(m\.)?search\.naver\.com$/', 'name' => 'Naver', 'key' => 'query'),
        array('pattern' => '/^search\.seznam\.cz$/', 'name' => 'Seznam', 'key' => 'q'),
        array('pattern' => '/^(.+\.)?search\.yahoo\./', 'name' => 'Yahoo!', 'key' => 'p'),
        array('pattern' => '/search\.msn\./', 'name' => 'MSN', 'key' => 'q'),
        array('pattern' => '/^(search|aolsearch)\.aol\.com$/', 'name' => 'AOL', 'key' => 'query'),
        array('pattern' => '/(^|\.)ask\.com$/', 'name' => 'Ask.com', 'key' => 'q'),
        array('pattern' => '/^www\.ask\.co\.uk$/', 'name' => 'Ask.com', 'key' => 'ask'),
        array('pattern' => '/^search\.earthlink\.net$/', 'name' => 'EarthLink', 'key' => 'q'),
        array('pattern' => '/^www\.netscape\.com$/', 'name' => 'Netscape', 'key' => 's'),
        array('pattern' => '/^(search|searcht)\.netscape\.com$/', 'name' => 'Netscape', 'key' => 'query'),
        array('pattern' => '/^www\.alltheweb\.com$/', 'name' => 'AlltheWeb', 'key' => 'q'),
        array('pattern' => '/^msxml\.excite\.com$/', 'name' => 'Excite', 'key' => 'qkw'),
        array('pattern' => '/^www\.metacrawler\.com$/', 'name' => 'MetaCrawler', 'key' => 'qkw'),
        array('pattern' => '/^dpxml\.webcrawler\.com$/', 'name' => 'WebCrawler', 'key' => 'qkw'),
        array('pattern' => '/^search\.lycos\.com$/', 'name' => 'Lycos', 'key' => 'query'),
        array('pattern' => '/^www\.hotbot\.com$/', 'name' => 'HotBot', 'key' => 'query'),
        array('pattern' => '/^search\.mamma\.com$/', 'name' => 'Mamma.com', 'key' => 'query'),
        array('pattern' => '/^search\.cometsystems\.com$/', 'name' => 'Comet Web Search', 'key' => 'qry'),
        array('pattern' => '/^www\.overture\.com$/', 'name' => 'Overture', 'key' => 'Keywords'),
        array('pattern' => '/^www\.looksmart\.com$/', 'name' => 'LookSmart', 'key' => 'key'),
        array('pattern' => '/^search\.looksmart\.com$/', 'name' => 'LookSmart', 'key' => 'qt'),
        array('pattern' => '/^search\.viewpoint\.com$/', 'name' => 'Viewpoint', 'key' => 'k'),
        array('pattern' => '/^search\.dmoz\.org$/', 'name' => 'Open Directory Project', 'key' => 'search'),
    );
}

/**
 * The engine names appended to the referring_search_engine ENUM by schema
 * step 11.0.166. Until a site has run it the column refuses them, so
 * init_tracking() stores one only once the column lists it. Pure.
 *
 * @return array
 */
function pg_visitor_search_engines_added()
{
    return array('Yandex', 'DuckDuckGo', 'Ecosia', 'Brave Search', 'Qwant', 'Startpage', 'Baidu', 'Naver', 'Seznam');
}

/**
 * The search engine a referring host belongs to. An AI assistant's host is
 * never a search engine, even under a search engine's domain
 * (gemini.google.com). Pure.
 *
 * @param string $host
 * @return array|null array('name' => string, 'key' => query parameter), null for none
 */
function pg_visitor_search_engine($host)
{
    $host = rtrim(strtolower(trim((string) $host)), '.');

    if ($host === '') {
        return null;
    }

    if (function_exists('pg_visitor_ai_assistant') && (pg_visitor_ai_assistant($host) !== '')) {
        return null;
    }

    foreach (pg_visitor_search_engines() as $engine) {
        if (preg_match($engine['pattern'], $host) === 1) {
            return array('name' => $engine['name'], 'key' => $engine['key']);
        }
    }

    return null;
}

/**
 * Whether visits.referring_search_engine accepts an engine name: the names
 * of the old list always, an appended one once the schema step has run. The
 * column's type is read once per request, and only for an appended name.
 *
 * @param string $name
 * @return bool
 */
function pg_visitor_search_engine_storable($name)
{
    static $type = null;

    if (!in_array($name, pg_visitor_search_engines_added(), true)) {
        return true;
    }

    if ($type === null) {
        $row = db_item("SHOW COLUMNS FROM visitors WHERE Field = 'referring_search_engine'");
        $type = (is_array($row) && isset($row['Type'])) ? (string) $row['Type'] : '';
    }

    return pg_visitor_enum_lists($type, $name);
}

/**
 * Whether a column type is a plain string type or an ENUM that lists the
 * value. Pure.
 *
 * @param string $type  SHOW COLUMNS Type
 * @param string $value
 * @return bool
 */
function pg_visitor_enum_lists($type, $value)
{
    $type = trim((string) $type);

    if ($type === '') {
        return false;
    }

    if (stripos($type, 'enum(') !== 0) {
        return (stripos($type, 'char') !== false) || (stripos($type, 'text') !== false);
    }

    return strpos($type, "'" . str_replace("'", "''", (string) $value) . "'") !== false;
}

/**
 * The query that finds the visit a request without a visit in its session
 * goes on with: the same address and codes, seen since $since. A request that
 * carries utm tags matches only a visit with the same source, medium and
 * campaign: the tags are written on the row it finds, so a second person
 * behind one address (an office, a phone operator) took the first one's visit
 * and gave it their own campaign. A medium beside a tracking code counts
 * without a source too (pg_visitor_code_tags()). A request without tags is
 * matched as before. An address the column cannot hold is matched by its
 * digest, never by the 0 all of them are stored as. Pure.
 *
 * @param string $ip_address
 * @param int    $since
 * @param string $tracking_code
 * @param string $affiliate_code
 * @param array  $utm utm_source, utm_medium, utm_campaign of the request
 * @param string|null $ip_match pg_visitor_ip_match(), null to match by the address
 * @return array array(SQL, values)
 */
function pg_visitor_same_visit_query($ip_address, $since, $tracking_code, $affiliate_code, array $utm = array(), $ip_match = null)
{
    $sql = "SELECT id
        FROM visitors
        WHERE
            " . (($ip_match === null) ? '(ip_address = IFNULL(INET_ATON(?), 0))' : '(ip_match = UNHEX(?))') . "
            AND (stop_timestamp > ?)
            AND (tracking_code = ?)
            AND (affiliate_code = ?)";
    $values = array(($ip_match === null) ? (string) $ip_address : (string) $ip_match, (string) $since, (string) $tracking_code, (string) $affiliate_code);

    if (((string) ($utm['utm_source'] ?? '') !== '') || ((string) ($utm['utm_medium'] ?? '') !== '')) {
        foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $tag) {
            $sql .= "
            AND (" . $tag . " = ?)";
            // The columns keep 100 characters.
            $values[] = mb_substr((string) ($utm[$tag] ?? ''), 0, 100, 'UTF-8');
        }
    }

    return array($sql . "
        ORDER BY stop_timestamp DESC
        LIMIT 1", $values);
}

/**
 * The utm tags a request without utm_source gives its visit through its
 * tracking code, null for none. A medium beside a code counts without a
 * source: a campaign e-mail's links carry their code and utm_medium=email.
 * That medium belongs to its code, so another code without one drops it, else
 * a poster's visit after an e-mail's read as an e-mail one. Tags that came
 * with a source stay. Pure.
 *
 * @param array  $get     the request's query
 * @param array  $session the visit's tags so far, utm_source and utm_medium
 * @param string $earlier the code the visitor carried before this request
 * @return array|null the five tags
 */
function pg_visitor_code_tags(array $get, array $session, $earlier)
{
    $read = function ($name) use ($get) {
        return (isset($get[$name]) && is_string($get[$name])) ? trim($get[$name]) : '';
    };

    if (($read('t') === '') || ($read('utm_source') !== '')) {
        return null;
    }

    $tags = array('utm_source' => '', 'utm_medium' => '', 'utm_campaign' => '', 'utm_term' => '', 'utm_content' => '');

    if ($read('utm_medium') !== '') {
        foreach (array_keys($tags) as $name) {
            $tags[$name] = $read($name);
        }

        return $tags;
    }

    $medium_of_code = ((string) ($session['utm_source'] ?? '') === '') && ((string) ($session['utm_medium'] ?? '') !== '');

    return ($medium_of_code && ($read('t') !== (string) $earlier)) ? $tags : null;
}

// The visitor's row in visitors for this request: opened or found again, with
// the tracking, affiliate and campaign codes and the referring site. Called
// by get_page.php for a page it draws and by page_view.php for a page the
// page cache answered (includes/fn/page_cache.php).
function init_tracking()
{
	// No visitor row for crawlers, scripts, uptime monitors or other Pinegrap
	// installations: the rule the record view counters share (seo.php).
	if (pg_request_is_automated()) {
		return;
	}

	// A HEAD request asks for the headers alone: nobody saw a page. Staff who
	// act as the customer are no visit of the customer's.
	if (pg_request_is_head($_SERVER) || pg_consent_staff_session($_SESSION['software'] ?? null)) {
		return;
	}

	$referring_search_engine = '';
	// The last campaign names the visit: a code in the address of a request
	// that belongs to an open visit is written on that visit below. One that
	// only comes back from the cookie is no new campaign.
	$visit_is_open = !empty($_SESSION['software']['visitor_id']);
	pg_visitor_visit_returned($visit_is_open);
	$code_arrived = false;
	$code_tags = null;
	// if there is a tracking code in the query string, then store tracking code in session and cookie (overwrite existing cookie, if there is one)
	if (isset($_GET['t']) && $_GET['t'])
	{
		$tracking_code = trim($_GET['t']);
		$code_arrived = ($tracking_code !== '');
		$code_tags = pg_visitor_code_tags($_GET, $_SESSION['software'] ?? array(), (string) get_tracking_code());
		$_SESSION['software']['tracking_code'] = $tracking_code;
		// If we have not already retrieved the tracking code duration from the db, then get it.
		// Tracking code duration is the number of days that tracking code should be stored.
		if (!defined('TRACKING_CODE_DURATION'))
		{
			define('TRACKING_CODE_DURATION', db("SELECT tracking_code_duration FROM config"));
		}
		// Set tracking code cookie.
		pg_consent_setcookie('analytics', 'software[tracking_code]', $tracking_code, time() + (86400 * TRACKING_CODE_DURATION));
		// else there is not a tracking code in the query string, so get tracking code
		
	}
	else
	{
		$tracking_code = get_tracking_code();
	}
	// if there is an affiliate code in the query string, then store affiliate code in session and cookie (overwrite existing cookie, if there is one)
	if (isset($_GET['a']) && $_GET['a'])
	{
		$affiliate_code = trim($_GET['a']);
		$_SESSION['software']['affiliate_code'] = $affiliate_code;
		// set affiliate code cookie for 10 years
		pg_consent_setcookie('marketing', 'software[affiliate_code]', $affiliate_code, time() + 315360000);
		// else there is not an affiliate code in the query string, so get affiliate code
		
	}
	else
	{
		$affiliate_code = get_affiliate_code();
	}
	// if there is an http referer and the http referer has not already been tracked
	if (isset($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER'] && !isset($_SESSION['software']['http_referer']))
	{
		// get the http referer host and remove www. from it. A referer
		// without a host ("foo", "/path", "https:///") has an empty one.
		$http_referer_host = str_replace('www.', '', (string) parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST));
		// remove www. and the port from http host. The referer host above
		// never carries the port, so a site served on one (127.0.0.1:8000)
		// counted its own pages as a referring site.
		$http_host = str_replace('www.', '', preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
		// if the http referer is not from the same host as the http host, then store http referer in session
		if ($http_referer_host != $http_host)
		{
			$_SESSION['software']['http_referer'] = $_SERVER['HTTP_REFERER'];
		}
	}
	$referer = '';
	if(isset($_SESSION['software']['http_referer'])){
		$referer = $_SESSION['software']['http_referer'];
	}
	

	// Read before the visitor's row is looked for: the campaign the visit came
	// with is part of what tells two visits of one address apart.
	// Assume that we don't need to update visitor or order utm tags, until we find out otherwise.
	$update_utm = false;
	// If utm tags appear in the URL, then store them in session, cookie and visitor record.
	// A link often carries utm_source alone; the tags it leaves out are stored
	// empty, as before, without a warning for each.
	if (isset($_GET['utm_source']) && $_GET['utm_source'])
	{
		$_SESSION['software']['utm_source'] = trim($_GET['utm_source']);
		$_SESSION['software']['utm_medium'] = trim($_GET['utm_medium'] ?? '');
		$_SESSION['software']['utm_campaign'] = trim($_GET['utm_campaign'] ?? '');
		$_SESSION['software']['utm_term'] = trim($_GET['utm_term'] ?? '');
		$_SESSION['software']['utm_content'] = trim($_GET['utm_content'] ?? '');
		$cookie_id = 0;
		if (!empty($_SESSION['software']['cookie_id']))
		{
			$cookie_id = db("SELECT id FROM cookies WHERE id = '" . e($_SESSION['software']['cookie_id']) . "'");
		}
		else if (!empty($_COOKIE['lsid']))
		{
			$cookie_id = db("SELECT id FROM cookies WHERE lsid = '" . e($_COOKIE['lsid']) . "'");
		}
		// If a cookie was found in the db, then update it.
		if ($cookie_id)
		{
			db("UPDATE cookies SET

                    utm_source = '" . e($_SESSION['software']['utm_source']) . "',

                    utm_medium = '" . e($_SESSION['software']['utm_medium']) . "',

                    utm_campaign = '" . e($_SESSION['software']['utm_campaign']) . "',

                    utm_term = '" . e($_SESSION['software']['utm_term']) . "',

                    utm_content = '" . e($_SESSION['software']['utm_content']) . "',

                    modified_timestamp = UNIX_TIMESTAMP()

                WHERE id = '" . e($cookie_id) . "'");
			// Otherwise a cookie was not found, so create one.  We store the UTM data in the db instead
			// of the actual cookie for performance reasons, so that the visitor's browser does not
			// have to send all of that UTM data in a cookie for every request.  We just store a UUID
			// value in the actual cookie, which connects to a db record.
			
		}
		else
		{
			$lsid = db("SELECT UUID()");
			db("INSERT INTO cookies (

                    lsid,

                    utm_source,

                    utm_medium,

                    utm_campaign,

                    utm_term,

                    utm_content,

                    created_timestamp,

                    modified_timestamp)

                VALUES (

                    '" . e($lsid) . "',

                    '" . e($_SESSION['software']['utm_source']) . "',

                    '" . e($_SESSION['software']['utm_medium']) . "',

                    '" . e($_SESSION['software']['utm_campaign']) . "',

                    '" . e($_SESSION['software']['utm_term']) . "',

                    '" . e($_SESSION['software']['utm_content']) . "',

                    UNIX_TIMESTAMP(),

                    UNIX_TIMESTAMP())");
			$cookie_id = mysqli_insert_id(db::$con);
			// Set cookie in visitor's browser for 10 years.  Even though we only care about the
			// UTM data for 30 days, we store the cookie for 10 years, because we might eventually
			// use this same cookie to store data for other features.
			pg_consent_setcookie('analytics', 'lsid', $lsid, time() + 315360000);
			// For 1 in 100 chance, delete cookies that have not been modified in a year.
			// The 1 in 100 chance is just added for performance reasons.
			if (rand(1, 100) == 1)
			{
				db("DELETE FROM cookies WHERE modified_timestamp < " . (time() - 31536000));
			}
		}
		$_SESSION['software']['cookie_id'] = $cookie_id;
		$update_utm = true;
	}
	// The tags of a code alone stay out of the cookies table: a later visit
	// that only brings the code back did not come by that e-mail.
	else if ($code_tags !== null)
	{
		foreach ($code_tags as $tag => $value)
		{
			$_SESSION['software'][$tag] = $value;
		}
		$update_utm = true;
		// Otherwise, there are no utm tags in the URL, so if we have not looked for utm tags in a
		// cookie yet for this session and there is a cookie, then do that, so they will be available
		// in the session.  We do this once per session.
		
	}
	else if (!isset($_SESSION['software']['utm_source']) and isset($_COOKIE['lsid']) && $_COOKIE['lsid'])
	{
		// If we have not already retrieved the tracking code duration from the db, then get it.
		// Tracking code duration is the number of days that tracking code should be stored.
		if (!defined('TRACKING_CODE_DURATION'))
		{
			define('TRACKING_CODE_DURATION', db("SELECT tracking_code_duration FROM config"));
		}
		// Try to find utm tag info in cookie that is less than the tracking code duration, from
		// the site settings.
		$cookie = db_item("SELECT

                id,

                utm_source,

                utm_medium,

                utm_campaign,

                utm_term,

                utm_content

            FROM cookies

            WHERE

                (lsid = '" . e($_COOKIE['lsid']) . "')

                AND (modified_timestamp > '" . (time() - (86400 * TRACKING_CODE_DURATION)) . "')");
		// If a cookie was found, then update session.
		if ($cookie)
		{
			$_SESSION['software']['cookie_id'] = $cookie['id'];
			$_SESSION['software']['utm_source'] = $cookie['utm_source'];
			$_SESSION['software']['utm_medium'] = $cookie['utm_medium'];
			$_SESSION['software']['utm_campaign'] = $cookie['utm_campaign'];
			$_SESSION['software']['utm_term'] = $cookie['utm_term'];
			$_SESSION['software']['utm_content'] = $cookie['utm_content'];
			$update_utm = true;
			// Otherwise a cookie could not be found, so remember that we have already done this check
			// by setting utm_source to blank.
			
		}
		else
		{
			$_SESSION['software']['utm_source'] = '';
		}
	}
	$referring_host_name = '';
	$referring_search_terms = '';
	
	// if visitor id is not already set in the session, then this is a new visitor
	// Record the visitor's REAL address. Behind a CDN or reverse proxy,
	// REMOTE_ADDR is the edge server, so every visitor previously collapsed
	// into a handful of addresses. waf_client_ip() returns REMOTE_ADDR
	// unchanged unless the operator has declared a trusted proxy, so this is
	// identical behaviour on plain hosting.
	$visitor_ip_address = function_exists('waf_client_ip')
		? waf_client_ip()
		: (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

	$visitor_user_agent = isset($_SERVER['HTTP_USER_AGENT'])
		? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255)
		: '';

	if (empty($_SESSION['software']['visitor_id']) || !$_SESSION['software']['visitor_id'])
	{
		// Legacy fallback: ignore host-tracker.com monitoring bot.
		if (mb_strpos($_SERVER['HTTP_USER_AGENT'] ?? '', 'host-tracker.com') !== false)
		{
			return;
		}
		// check to see if visitor should be connected to an existing visitor record
		// (e.g. if the visitor is a robot that just recently visited)
		// if all of the data is the same (e.g. ip address) and the visitor visited in the last 30 minutes,
		// then we will connect the visitor to an existing record
		$thirty_minutes_ago = time() - 1800;

		// http_referer was deliberately REMOVED from this key.
		//
		// Only a client that ignores cookies ever reaches this branch, and
		// that is almost exclusively automated traffic. Such a client sends a
		// different referer on every page it walks, so requiring the referer
		// to match meant the lookup never matched — and a brand new visitor
		// row was inserted for each individual request. One crawler reading a
		// blog therefore registered as tens of thousands of "visitors", which
		// is why the site counter ran far ahead of Google Analytics (which is
		// JavaScript-based and counts none of them).
		//
		// Campaign attribution does not depend on the referer here:
		// tracking_code, affiliate_code and the utm tags are part of the key
		// (pg_visitor_same_visit_query()), so a visitor arriving under a
		// different campaign still opens a new record.
		//
		// ORDER BY + LIMIT make the choice deterministic now that more than
		// one row can match; the most recently active record wins.
		$visitor_ip_match = pg_visitor_ip_match_ready() ? pg_visitor_ip_match($visitor_ip_address) : null;
		list($query, $values) = pg_visitor_same_visit_query($visitor_ip_address, $thirty_minutes_ago, $tracking_code, $affiliate_code, $_SESSION['software'] ?? array(), $visitor_ip_match);
		$result = db_q($query, $values) or output_error(lang('Query failed.'));
		// if a matching visitor was found, connect visitor to existing record
		if (mysqli_num_rows($result) > 0)
		{
			$row = mysqli_fetch_assoc($result);
			$_SESSION['software']['visitor_id'] = $row['id'];
			// else a matching visitor was not found, so create new visitor record
			
		}
		else
		{
			// if number of visits cookie is set
			if (!empty($_COOKIE['software']['number_of_visits']))
			{
				$first_visit = 0;
				pg_consent_setcookie('analytics', 'software[number_of_visits]', $_COOKIE['software']['number_of_visits'] + 1, time() + 315360000);
				// else number of visits cookie is not set
				
			}
			else
			{
				$first_visit = 1;
				pg_consent_setcookie('analytics', 'software[number_of_visits]', '1', time() + 315360000);
			}
			// if there is an http referer
			if ($referer)
			{
				// Parse the stored referer rather than this request's. It is
				// stored on the first page of the visit; if that page ended
				// before the visitor record was created, this request may
				// carry another referer or none.
				$referer_parts = parse_url($referer);
				if (!is_array($referer_parts))
				{
					$referer_parts = array();
				}
				$referring_host_name = $referer_parts['host'] ?? '';
				// check to see if the referring host is a search engine and find search query delimiter.
				// The host and not the whole address: flask.com, or another
				// site's address that merely contains "www.google", is no search engine.
				$delimiter = '';
				$engine = pg_visitor_search_engine($referring_host_name);
				if (($engine !== null) && pg_visitor_search_engine_storable($engine['name']))
				{
					$referring_search_engine = $engine['name'];
					$delimiter = $engine['key'];
				}
				// if a delimiter was found, get search terms. Search engines
				// mostly send their bare address now (https://www.google.com/),
				// so there is often no query string at all.
				if ($delimiter && isset($referer_parts['query']))
				{
					// get query string items
					parse_str($referer_parts['query'], $query_string_items);
					// get referring search terms from query string. parse_str()
					// has already decoded them: decoding again turned "c%2B%2B"
					// into "c  ". A repeated parameter (q[]=x) arrives as an
					// array, which trim() refused with an error page.
					$search_terms = $query_string_items[$delimiter] ?? '';
					$referring_search_terms = is_string($search_terms) ? trim($search_terms) : '';
				}
			}
			
			$visitor_currency_code = '';
			if(defined('VISITOR_CURRENCY_CODE') && VISITOR_CURRENCY_CODE != ''){
			    $visitor_currency_code = VISITOR_CURRENCY_CODE;
			}
			// user_agent arrived in 2026.2.5. Probed rather than assumed so an
			// install that has taken the code update but not the database
			// upgrade keeps tracking visitors instead of failing every page
			// view with an unknown-column error.
			$sql_user_agent_column = '';
			$sql_user_agent_value = '';
			$values = array();

			if (function_exists('waf_table_has_column')
				&& waf_table_has_column('visitors', 'user_agent')
			) {
				$sql_user_agent_column = 'user_agent,';
				$sql_user_agent_value = '?,';
				$values[] = (string) $visitor_user_agent;
			}

			// Since 2026.4.10 (10.6) the referring address and the user agent
			// are kept once each in visitor_texts and the row names them by
			// number (includes/fn/visitor_texts.php). Where the list cannot be
			// written the texts go into the row as before.
			$sql_text_columns = '';
			$sql_text_values = '';
			$sql_referer = $referer;

			if (function_exists('pg_visitor_texts_ready') && pg_visitor_texts_ready()) {

				$referer_text_id = pg_visitor_text_id(PG_VISITOR_TEXT_REFERER, $referer);
				$agent_text_id = pg_visitor_text_id(PG_VISITOR_TEXT_AGENT, $visitor_user_agent);

				if (($referer_text_id !== false) && ($agent_text_id !== false)) {
					$sql_text_columns = 'http_referer_id, user_agent_id,';
					$sql_text_values = (int) $referer_text_id . ', ' . (int) $agent_text_id . ',';
					$sql_referer = '';

					if ($sql_user_agent_column !== '') {
						$values = array('');
					}
				}
			}

			// Where the visit comes from (includes/geo.php): the country from
			// the edge's header, the web server or the site's IP list, the city
			// only from Cloudflare's CF-IPCity. Tor (T1) is no country. An
			// order later overwrites both with its billing address.
			$visitor_country = function_exists('pg_geo_country_code') ? pg_geo_country_code() : '';
			$visitor_country = ($visitor_country === 'T1') ? '' : $visitor_country;
			$visitor_city = function_exists('pg_geo_city') ? pg_geo_city() : '';

			// Hex digits only (pg_visitor_ip_match()).
			if ($visitor_ip_match !== null) {
				$sql_text_columns .= ' ip_match,';
				$sql_text_values .= " UNHEX('" . $visitor_ip_match . "'),";
			}

			$query = "INSERT INTO visitors (

                        $sql_user_agent_column

                        $sql_text_columns

                        ip_address,

                        http_referer,

                        referring_host_name,

                        referring_search_engine,

                        referring_search_terms,

                        first_visit,

                        tracking_code,

                        currency_code,

                        affiliate_code,

                        country,

                        city,

                        start_timestamp,

                        stop_timestamp)

                     VALUES (

                        $sql_user_agent_value

                        $sql_text_values

                        IFNULL(INET_ATON(?), 0),

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        ?,

                        UNIX_TIMESTAMP(),

                        UNIX_TIMESTAMP())";
			$values = array_merge($values, array(
				(string) $visitor_ip_address,
				(string) $sql_referer,
				(string) $referring_host_name,
				(string) $referring_search_engine,
				(string) $referring_search_terms,
				(string) $first_visit,
				(string) $tracking_code,
				(string) $visitor_currency_code,
				(string) $affiliate_code,
				(string) $visitor_country,
				(string) $visitor_city));
			$result = db_q($query, $values) or output_error(lang('Query failed.'));
			$_SESSION['software']['visitor_id'] = mysqli_insert_id(db::$con);

			// Count the new session in the hourly rollup. Placed here rather
			// than derived later so the counter measures exactly what the old
			// reports measured: a visitors row whose start_timestamp is now.
			pg_record_visitor_session();
		}
	}
	// A visit found or opened by this request carries the code already.
	if ($visit_is_open && $code_arrived)
	{
		// The column keeps 100 characters.
		db_q("UPDATE visitors SET tracking_code = ?, stop_timestamp = UNIX_TIMESTAMP() WHERE id = ?", array(
			mb_substr($tracking_code, 0, 100, 'UTF-8'), (string) $_SESSION['software']['visitor_id']));
	}
	// If the utm tags for the visitor or order should be updated, then do that.
	if ($update_utm)
	{
		if ($_SESSION['software']['visitor_id'])
		{
			db("UPDATE visitors

                SET

                    utm_source = '" . e($_SESSION['software']['utm_source']) . "',

                    utm_medium = '" . e($_SESSION['software']['utm_medium']) . "',

                    utm_campaign = '" . e($_SESSION['software']['utm_campaign']) . "',

                    utm_term = '" . e($_SESSION['software']['utm_term']) . "',

                    utm_content = '" . e($_SESSION['software']['utm_content']) . "',

                    stop_timestamp = UNIX_TIMESTAMP()

                WHERE id = '" . e($_SESSION['software']['visitor_id']) . "'");
		}
		if (($_SESSION['ecommerce']['order_id'] ?? ''))
		{
			db("UPDATE orders

                SET

                    utm_source = '" . e($_SESSION['software']['utm_source']) . "',

                    utm_medium = '" . e($_SESSION['software']['utm_medium']) . "',

                    utm_campaign = '" . e($_SESSION['software']['utm_campaign']) . "',

                    utm_term = '" . e($_SESSION['software']['utm_term']) . "',

                    utm_content = '" . e($_SESSION['software']['utm_content']) . "'

                WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'");
		}
	}

	// The visitor journey's browser key is read or written here, before the
	// page prints anything (its cookie is a header); the visit row follows
	// in update_visitor_page_data().
	pg_lead_request_browser();

	// The journey keeps its own copy of the visit's channel and campaign.
	if ($visit_is_open && ($code_arrived || !empty($_GET['utm_source'])))
	{
		pg_lead_visit_campaign($_SESSION['software']['visitor_id']);
	}
}

function update_visitor_page_data($page_name, $page_id = 0)
{
    // A crawler, a script or another Pinegrap installation opens no visitor
    // row (init_tracking()), so its view is no page view either: counted in
    // the hourly rollups it raised the Traffic line's and the Content lists'
    // page views above the visits' own.
    if (pg_request_is_automated()) {
        return;
    }

    if (pg_request_is_head($_SERVER) || pg_consent_staff_session($_SESSION['software'] ?? null)) {
        return;
    }

    pg_record_visitor_page_view($page_id, $page_name);

    // init_tracking() opens no visitor record for a crawler, another Pinegrap
    // installation or an uptime monitor, so there is no row to update.
    $visitor_id = (int) ($_SESSION['software']['visitor_id'] ?? 0);

    if ($visitor_id <= 0) {
        return;
    }

    // check to see if landing page name has already been set
    $query = "SELECT landing_page_name

             FROM visitors

             WHERE id = ?";
    $result = db_q($query, array((string) $visitor_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    // The session can name a row that is gone: a restored backup, a table
    // emptied by hand.
    if (!is_array($row)) {
        return;
    }
    $existing_landing_page_name = $row['landing_page_name'];
    // if there is not an existing landing page name, prepare sql for landing page name update
    if (!$existing_landing_page_name) {
        $sql_landing_page_name = "landing_page_name = ?,";
        $values = array((string) $page_name, (string) $visitor_id);
    } else {
        $sql_landing_page_name = '';
        $values = array((string) $visitor_id);
    }
    // The browser came back with its visit: nothing looks for it by its
    // address any more.
    $sql_ip_match = (pg_visitor_visit_returned() && pg_visitor_ip_match_ready()) ? 'ip_match = NULL,' : '';
    // update visitor record
    $query = "UPDATE visitors

             SET

                $sql_landing_page_name

                $sql_ip_match

                page_views = page_views + 1,

                stop_timestamp = UNIX_TIMESTAMP()

             WHERE id = ?";
    $result = db_q($query, $values) or output_error(lang('Query failed.'));

    // The visitor journey's own copy of the visit, only for a browser that
    // allowed marketing cookies (includes/fn/lead_journey_store.php).
    pg_lead_page_view($visitor_id, (string) $page_name);
}
// this function lowercases a keyword and folds the four forms of the letter i onto one
// another. turkish treats the dotless "ı" and the dotted "i" as two different letters,
// and unicode's default lowercasing of "İ" leaves a combining dot behind that then
// matches nothing, so "İstanbul" and "istanbul" would count as two separate keywords.
// english is unaffected, "I" and "i" already fold together there.
//
// this is the conservative fold, used when deciding that two keywords are the same one
// written twice. accents are left alone here on purpose: dropping one of them would
// throw away a term the operator typed, and in turkish "kar" and "kâr" really are two
// different words.
function fold_keyword_for_duplicates($keyword)
{
    $keyword = str_replace(
        array('I', 'İ', 'ı'),
        array('i', 'i', 'i'),
        (string) $keyword);
    return mb_strtolower(trim($keyword), 'UTF-8');
}
// this function folds a keyword for matching a visitor's search query against it. it goes
// further than the fold above and removes accents as well, because that is what the site
// search did before the comparison moved into php: both keyword columns are
// utf8mb4_unicode_ci, so the sql equality test this replaced already ignored accents and
// a visitor typing "bahce" reached a page tagged "Bahçe". comparing in php without this
// would quietly take that away.
function fold_keyword_for_matching($keyword)
{
    static $accented_letters = array(
        'á','à','â','ä','ã','å','ā','ă','ą',  'æ',
        'ç','ć','č',  'ď','đ',
        'é','è','ê','ë','ē','ĕ','ė','ę','ě',
        'ğ','ĝ','ġ','ģ',  'ĥ',
        'í','ì','î','ï','ĩ','ī','ĭ','į',  'ĵ',  'ķ',
        'ĺ','ľ','ł',  'ñ','ń','ň','ņ',
        'ó','ò','ô','ö','õ','ø','ō','ŏ','ő',  'œ',
        'ŕ','ř',  'ś','ŝ','ş','š',  'ß',
        'ţ','ť','ŧ',
        'ú','ù','û','ü','ũ','ū','ŭ','ů','ű','ų',
        'ŵ',  'ý','ÿ','ŷ',  'ź','ż','ž');
    static $plain_letters = array(
        'a','a','a','a','a','a','a','a','a',  'ae',
        'c','c','c',  'd','d',
        'e','e','e','e','e','e','e','e','e',
        'g','g','g','g',  'h',
        'i','i','i','i','i','i','i','i',  'j',  'k',
        'l','l','l',  'n','n','n','n',
        'o','o','o','o','o','o','o','o','o',  'oe',
        'r','r',  's','s','s','s',  'ss',
        't','t','t',
        'u','u','u','u','u','u','u','u','u','u',
        'w',  'y','y','y',  'z','z','z');
    return str_replace($accented_letters, $plain_letters, fold_keyword_for_duplicates($keyword));
}
// this function merges two comma separated keyword lists into one, keeping the order of
// the first list and dropping blank and repeated terms. it is used wherever a page arrives
// carrying the retired meta keywords field alongside its promote on keyword list.
//
// there is no length limit because there is no column limit: page_search_keywords and
// page_meta_keywords are both longtext.
function merge_keyword_lists($first_list, $second_list)
{
    $terms = array();
    $found_keywords = array();
    $candidates = array_merge(
        explode(',', (string) $first_list),
        explode(',', (string) $second_list));
    foreach ($candidates as $keyword) {
        $keyword = trim($keyword);
        if ($keyword == '') {
            continue;
        }
        $found_keyword = fold_keyword_for_duplicates($keyword);
        if (isset($found_keywords[$found_keyword])) {
            continue;
        }
        $found_keywords[$found_keyword] = true;
        $terms[] = $keyword;
    }
    return implode(', ', $terms);
}
// this function returns the ids of the pages that the site search should promote for a
// search query, which are the pages whose promote on keyword list contains that query as
// one of its terms.
//
// the comparison happens here instead of in the query for two reasons. the list is comma
// separated, so an equality test in sql only ever matched a page that had exactly one
// keyword in it and silently ignored every page with a real list. and the turkish forms
// of the letter i need folding that no sql collation gives us.
function get_page_ids_promoted_on_keyword($query)
{
    $page_ids = array();
    $query_keyword = fold_keyword_for_matching($query);
    if ($query_keyword == '') {
        return $page_ids;
    }
    $pages = db_items(
        "SELECT page_id, page_search_keywords
        FROM page
        WHERE (page_search = '1') AND (page_search_keywords != '')");
    // loop through the searchable pages and keep the ones that list this keyword
    foreach ($pages as $page) {
        foreach (explode(',', (string) $page['page_search_keywords']) as $keyword) {
            if (fold_keyword_for_matching($keyword) === $query_keyword) {
                $page_ids[] = (int) $page['page_id'];
                break;
            }
        }
    }
    return $page_ids;
}
// this function turns a list of page ids into a value that can be used with sql IN and
// NOT IN. every id is cast to an integer here, so the result is safe to embed whatever
// the caller passed in. a zero is returned for an empty list, because IN () is a syntax
// error and no page has an id of zero, so IN (0) matches nothing and NOT IN (0) matches
// everything.
function get_page_id_list_for_sql($page_ids)
{
    $integer_ids = array();
    foreach ($page_ids as $page_id) {
        $integer_ids[] = (int) $page_id;
    }
    if (count($integer_ids) == 0) {
        return '0';
    }
    return implode(', ', $integer_ids);
}
// this function will update the keywords in the tag cloud keywords table for a page.
// the keywords come from the promote on keyword field (page_search_keywords), which is
// the same list the site search promotes the page on.
function update_tag_cloud_keywords_for_page($page_id, $new_page_search, $new_search_keywords, $original_page_search, $original_search_keywords)
{
    // if the new include in site search in on, and if there is data in the new promote on keyword field, then update the tag cloud table
    if (($new_page_search == 1) && ($new_search_keywords != '')) {
        // break the keywords into an array
        $new_keywords = explode(',', $new_search_keywords);
        // loop through the keywords to tag to only add keywords that are not blank and remove any extra spaces before and after the keyword
        foreach ($new_keywords as $key => $new_keyword) {
            if ($new_keyword != '') {
                $new_keywords[$key] = trim($new_keyword);
            }
        }
        // remove duplicate entries from the array
        $new_keywords = array_unique($new_keywords);
        // if the original page search is on and if there are original keywords, then there is going to be records in the database,
        // so remove the original keywords from the new keywords array and remove the orignal keywords from the database if they need to be removed
        if (($original_page_search == 1) && ($original_search_keywords != '')) {
            // break the keywords into an array
            $original_keywords = explode(',', $original_search_keywords);
            // loop through the keywords to tag to only add keywords that are not blank and remove any extra spaces before and after the keyword
            foreach ($original_keywords as $key => $original_keyword) {
                if ($original_keyword != '') {
                    $original_keywords[$key] = trim($original_keyword);
                }
            }
            // remove duplicate entries from the array
            $original_keywords = array_unique($original_keywords);
            // loop through the old and new keywords arrays to remove any keywords that are in both, and to remove old keywords that are not in the new keywords array
            foreach ($original_keywords as $original_keyword) {
                $found_keyword = false;
                foreach ($new_keywords as $key => $new_keyword) {
                    // if the original keyword matches the new keyword, then remove it from the new keywords array and indicate that a keyword was found
                    if ($original_keyword == $new_keyword) {
                        unset($new_keywords[$key]);
                        $found_keyword = true;
                    }
                }
                // if a keyword was not found, then remove it from the database
                if ($found_keyword == false) {
                    $query = "DELETE FROM tag_cloud_keywords WHERE ((keyword = ?) AND (item_id = ?) AND (item_type = 'page'))";
                    $result = db_q($query, array((string) $original_keyword, (string) $page_id)) or output_error(lang('Query failed.'));
                }
            }
        }
        // loop through the new keywords and add them to the database
        foreach ($new_keywords as $key => $new_keyword) {
            // if the new keyword is not blank, then insert the keyword
            if ($new_keyword != '') {
                $query = "INSERT INTO tag_cloud_keywords 

                    (

                        keyword, 

                        item_id, 

                        item_type

                    ) VALUES (

                        ?,

                        ?,

                        'page'

                    )";
                $result = db_q($query, array((string) $new_keyword, (string) $page_id)) or output_error(lang('Query failed.'));
            }
        }
        // else if the original page search is on and the original keywords are not blank, then remove any keywords for this page from the database
    } elseif (($original_page_search == 1) && ($original_search_keywords != '')) {
        $query = "DELETE FROM tag_cloud_keywords WHERE item_id = ? AND item_type = 'page'";
        $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    }
}
// this function gets all product groups within the parent product group that was passed into this function
function get_product_groups_in_product_group_tree($parent_product_group_id = 0, $all_product_groups = array())
{
    $product_groups = array();
    // if this is the first time this function has run, then get all product groups and put them in an array,
    // and add the first parent product group to the array
    if (count($all_product_groups) == 0) {
        // get all product groups
        $query = "SELECT

                id,

                parent_id,

                display_type

            FROM product_groups

            ORDER BY sort_order, name";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        // add each product group to an array
        while ($row = mysqli_fetch_assoc($result)) {
            $all_product_groups[] = $row;
        }
        // loop through all product groups to add the parent product group to the array
        foreach ($all_product_groups as $product_group) {
            if ($product_group['id'] == $parent_product_group_id) {
                $product_groups[] = $product_group;
            }
        }
    }
    $child_product_groups = array();
    // loop through all product groups to get child product groups
    foreach ($all_product_groups as $product_group) {
        // if this product group's parent id is equal to the parent product group id then it's a child,
        // so add it to the product groups array, and then get it's children if it has any
        if ($product_group['parent_id'] == $parent_product_group_id) {
            $product_groups[] = $product_group;
            // if this product group is a browse product group, then get it's child product groups
            if ($product_group['display_type'] == 'browse') {
                $child_product_groups = get_product_groups_in_product_group_tree($product_group['id'], $all_product_groups);
            }
            // add the children to the product groups array
            $product_groups = array_merge($product_groups, $child_product_groups);
        }
    }
    return $product_groups;
}
// this function updates the tag cloud keywords that are in products and product groups whenever a search results page type is modified
function update_tag_cloud_keywords_for_search_results_page_type($page_id, $new_search_results_search_catalog_items, $new_search_results_product_group_id, $extra = '')
{
    // get search catalog items and product group id for this page
    $query = "SELECT search_catalog_items, product_group_id FROM search_results_pages WHERE page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    // A page that is new, or only now becoming this type, has no row yet: the shop search was off.
    $row = mysqli_fetch_assoc($result) ?: array('search_catalog_items' => 0, 'product_group_id' => 0);
    $original_search_catalog_items = $row['search_catalog_items'];
    $original_product_group_id = $row['product_group_id'];
    if ($original_search_catalog_items == '') {
        $original_search_catalog_items = 0;
    }
    if ($new_search_results_product_group_id == '') {
        $new_search_results_product_group_id = 0;
    }
    // if "search products" has been enabled, or if "search products" is enabled and if the search results product group id is different than the current search results product group id value,
    // then update the tag cloud tables accordingly
    if ((($original_search_catalog_items == 0) && ($new_search_results_search_catalog_items == 1)) || (($new_search_results_search_catalog_items == 1) && ($new_search_results_product_group_id != $original_product_group_id))) {
        // if the search catalog items was already on, and if the selected product group has changed, then remove all of the xref records and keywords from the tag cloud tables for the items inside of the original product group
        if (($original_search_catalog_items == 1) && ($new_search_results_product_group_id != $original_product_group_id)) {
            delete_tag_cloud_keywords_for_search_results_page($page_id);
        }
        // call function that is responsible for updating the tag cloud keywords for the search results page's product group
        update_tag_cloud_keywords_for_search_results_page_product_group($page_id, $new_search_results_product_group_id);
        // else if "search products" is being turned off, or if the records need to be deleted,
        // then remove all of the xref records and keywords from the tag cloud tables for the items inside of the original product group
    } elseif (($original_search_catalog_items == 1) && ($new_search_results_search_catalog_items == 0)) {
        delete_tag_cloud_keywords_for_search_results_page($page_id);
    }
}
// takes down a search results page's rows: its membership rows, and the keywords of the items no other search results page lists
function delete_tag_cloud_keywords_for_search_results_page($page_id)
{
    // the page's items, each once: type and id => row
    $items = array();
    $query = "SELECT DISTINCT item_id, item_type FROM tag_cloud_keywords_xref WHERE search_results_page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $items[$row['item_type'] . ' ' . $row['item_id']] = $row;
    }
    if (count($items) == 0) {
        return;
    }
    // an item that another search results page lists keeps its keywords
    $query = "SELECT DISTINCT item_id, item_type FROM tag_cloud_keywords_xref WHERE search_results_page_id != ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        unset($items[$row['item_type'] . ' ' . $row['item_id']]);
    }
    $ids = array();
    foreach ($items as $item) {
        $ids[$item['item_type']][] = (int) $item['item_id'];
    }
    // The membership rows go last: a request that ends in between leaves them,
    // so the next one still finds which keywords have to go.
    foreach ($ids as $item_type => $type_ids) {
        foreach (array_chunk($type_ids, 500) as $chunk) {
            $query = "DELETE FROM tag_cloud_keywords WHERE (item_id IN (" . implode(',', $chunk) . ")) AND (item_type = ?)";
            $result = db_q($query, array((string) $item_type)) or output_error(lang('Query failed.'));
        }
    }
    $query = "DELETE FROM tag_cloud_keywords_xref WHERE search_results_page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
}
/**
 * Writes rows in the order given, 500 to a statement: a search results page
 * over a large shop writes tens of thousands, and one statement a row takes
 * most of the save.
 *
 * @param string $table
 * @param array  $columns column names
 * @param array  $rows    lists of values, in the order of $columns
 */
function pg_tag_cloud_insert_rows($table, $columns, $rows)
{
    foreach (array_chunk($rows, 500) as $chunk) {
        $values = array();
        foreach ($chunk as $row) {
            foreach ($row as $value) {
                $values[] = (string) $value;
            }
        }
        $one_row = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $query = "INSERT INTO $table (" . implode(', ', $columns) . ") VALUES " . implode(', ', array_fill(0, count($chunk), $one_row));
        $result = db_q($query, $values) or output_error(lang('Query failed.'));
    }
}
/**
 * The product groups the tag cloud of a search results page over a product
 * group is made from: what the group covers (pg_product_group_covers()), and
 * for a page set to a variant set the set's products too, whose words the
 * search finds the set by. A group that is gone gives nothing, also when
 * groups are still stored under it. A list may be empty: whoever reads by it
 * makes no read then.
 *
 * @param int|string $product_group_id 0 for the whole shop
 * @return array sets (the variant sets, whose own keywords count) and
 *               holders (the groups whose products count), lists of ids
 */
function pg_tag_cloud_groups($product_group_id)
{
    $product_group_id = (int) $product_group_id;
    $product_groups = db_items("SELECT id, parent_id, display_type FROM product_groups ORDER BY sort_order, name");
    $covers = pg_product_group_covers($product_group_id, $product_groups);

    if (($product_group_id !== 0) && !in_array($product_group_id, array_map('intval', array_column($product_groups, 'id')), true)) {
        return array('sets' => array(), 'holders' => array());
    }

    if (in_array($product_group_id, $covers['sets'], true)) {
        $covers['browse'][] = $product_group_id;
    }

    return array('sets' => $covers['sets'], 'holders' => $covers['browse']);
}
function update_tag_cloud_keywords_for_search_results_page_product_group($page_id, $new_search_results_product_group_id)
{
    $groups = pg_tag_cloud_groups($new_search_results_product_group_id);
    $items = array();

    if ($groups['sets']) {
        $query = "SELECT id, keywords FROM product_groups WHERE (id IN (" . implode(',', $groups['sets']) . ")) AND (display_type = 'select')";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = array(
                'type' => 'product_group',
                'id' => $row['id'],
                'keywords' => $row['keywords']
            );
        }
    }

    if ($groups['holders']) {
        $query = "SELECT

                products.id,

                products.keywords,

                products.enabled

            FROM products_groups_xref

            LEFT JOIN products ON products.id = products_groups_xref.product

            WHERE products_groups_xref.product_group IN (" . implode(',', $groups['holders']) . ")";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = array(
                'type' => 'product',
                'id' => $row['id'],
                'keywords' => $row['keywords'],
                'enabled' => $row['enabled']
            );
        }
    }
    // the keywords stored for each item: type and id => list of keywords.
    // Listed per item, as every item is held against its own rows only.
    $stored_keywords = array();
    $query = "SELECT keyword, item_id, item_type FROM tag_cloud_keywords WHERE (item_type = 'product') OR (item_type = 'product_group')";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $stored_keywords[$row['item_type'] . ' ' . $row['item_id']][] = $row['keyword'];
    }
    // The page's members so far: a save may build a page more than once (for
    // the group and for its parent), and an item is a member of it once.
    $listed_items = array();
    $query = "SELECT DISTINCT item_id, item_type FROM tag_cloud_keywords_xref WHERE search_results_page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $listed_items[$row['item_type'] . ' ' . $row['item_id']] = true;
    }
    $keyword_rows = array();
    $xref_rows = array();
    // loop through each item to add it's keywords to the tag cloud
    foreach ($items as $item) {
        // a membership row whose product is gone has no id and is stored under 0
        $item_key = $item['type'] . ' ' . (int) $item['id'];
        // trim the keywords and remove duplicates
        $item_keywords = array_unique(array_map('trim', explode(',', (string) $item['keywords'])));
        // A disabled product offers no keywords; its xref row below stays, so
        // turning it back on brings its keywords back (pg_tag_cloud_follow_products()).
        if (($item['type'] == 'product') && ((string) $item['enabled'] !== '1')) {
            $item_keywords = array();
        }
        foreach ($item_keywords as $item_keyword) {
            if ($item_keyword == '') {
                continue;
            }
            // A keyword the item already has is not written again. in_array()
            // compares loosely on purpose: "10" and "10.0" count as one.
            if (isset($stored_keywords[$item_key]) && in_array($item_keyword, $stored_keywords[$item_key])) {
                continue;
            }
            $stored_keywords[$item_key][] = $item_keyword;
            $keyword_rows[] = array($item_keyword, $item['id'], $item['type']);
        }
        // a product listed in several groups has one membership row
        if (!isset($listed_items[$item_key])) {
            $listed_items[$item_key] = true;
            $xref_rows[] = array($page_id, (int) $item['id'], $item['type']);
        }
    }
    pg_tag_cloud_insert_rows('tag_cloud_keywords', array('keyword', 'item_id', 'item_type'), $keyword_rows);
    pg_tag_cloud_insert_rows('tag_cloud_keywords_xref', array('search_results_page_id', 'item_id', 'item_type'), $xref_rows);
}

// sitemap.xml is drawn from every public page, product, record and event,
// which takes seconds on a large site, so the drawn file is kept in
// data/cache/sitemap.txt under config.page_cache_generation. Every write that
// may change what pages show raises that number once its request ends
// (pg_page_cache_mark_dirty(), whether or not pages are stored), so a copy
// made before the write is drawn again. A copy older than
// PG_SITEMAP_CACHE_TTL is drawn again too: it bounds what the number does not
// see (records and comments sent by visitors, the index answer a translated
// page keeps when it is drawn, a GET write, a change made in the database).
// A copy of another software version is never read.

// Seconds a kept sitemap is served before it is drawn again anyway.
define('PG_SITEMAP_CACHE_TTL', 3600);

// Seconds a request with no kept copy waits for the one another request is
// drawing before it draws the sitemap itself.
define('PG_SITEMAP_CACHE_WAIT', 15);

// The layout of the kept file; a file of another layout is a miss.
define('PG_SITEMAP_CACHE_FORMAT', 1);

/**
 * The file the drawn sitemap is kept in.
 *
 * @return string
 */
function pg_sitemap_cache_file()
{
    return PG_FUNCTIONS_DIR . '/data/cache/sitemap.txt';
}

/**
 * The kept file: one line of JSON (layout, time drawing began, generation,
 * software version, whether it lists any address), then the sitemap.
 *
 * @param array  $meta created, generation, version, urls_exist
 * @param string $content
 * @return string '' when the line cannot be written
 */
function pg_sitemap_cache_pack(array $meta, $content)
{
    $line = json_encode(array(
        'v' => PG_SITEMAP_CACHE_FORMAT,
        'created' => (int) ($meta['created'] ?? 0),
        'generation' => (int) ($meta['generation'] ?? 0),
        'version' => (string) ($meta['version'] ?? ''),
        'urls_exist' => !empty($meta['urls_exist']),
    ), JSON_UNESCAPED_SLASHES);

    return is_string($line) ? $line . "\n" . (string) $content : '';
}

/**
 * Reads the kept file back; null for anything that is not one whole.
 *
 * @param string $raw
 * @return array|null ['meta' => [created, generation, version, urls_exist], 'content' => string]
 */
function pg_sitemap_cache_unpack($raw)
{
    $raw = (string) $raw;
    $eol = strpos($raw, "\n");

    if ($eol === false) {
        return null;
    }

    $meta = json_decode(substr($raw, 0, $eol), true);

    if (!is_array($meta) || ((int) ($meta['v'] ?? 0) !== PG_SITEMAP_CACHE_FORMAT)
        || !isset($meta['created'], $meta['generation'], $meta['version'], $meta['urls_exist'])) {
        return null;
    }

    $content = (string) substr($raw, $eol + 1);

    // A cut file has no closing tag.
    if (substr(rtrim($content), -9) !== '</urlset>') {
        return null;
    }

    return array(
        'meta' => array(
            'created' => (int) $meta['created'],
            'generation' => (int) $meta['generation'],
            'version' => (string) $meta['version'],
            'urls_exist' => (bool) $meta['urls_exist'],
        ),
        'content' => $content,
    );
}

/**
 * What a kept sitemap is worth now: 'fresh' to serve, 'stale' to draw again
 * (the old copy still answers while another request draws it), 'miss' when
 * there is none or it belongs to another software version.
 *
 * @param array|null $entry pg_sitemap_cache_unpack()
 * @param int        $generation config.page_cache_generation
 * @param string     $version
 * @param int        $now
 * @param int        $ttl
 * @return string
 */
function pg_sitemap_cache_state($entry, $generation, $version, $now, $ttl)
{
    if (!is_array($entry) || ($entry['meta']['version'] !== (string) $version)) {
        return 'miss';
    }

    $age = (int) $now - $entry['meta']['created'];

    // A clock set back leaves a copy from the future; it is not trusted.
    if (($entry['meta']['generation'] !== (int) $generation) || ($age >= (int) $ttl) || ($age < -60)) {
        return 'stale';
    }

    return 'fresh';
}

/**
 * get_sitemap_info() through the kept copy. When stale, the request that
 * takes the lock draws it and the others get the old copy; with no copy the
 * others wait for the one being drawn (PG_SITEMAP_CACHE_WAIT). Drawn
 * every time before the upgrade step that adds the generation.
 *
 * @return array content, urls_exist, cache (hit, stale, miss, off)
 */
function pg_sitemap_info_cached()
{
    require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

    if (!function_exists('pg_page_cache_generation') || !pg_schema_has('config', 'page_cache_generation')) {
        return get_sitemap_info() + array('cache' => 'off');
    }

    // Read before drawing: a write during the draw raises the number past
    // the one the copy is kept under, so the copy is drawn again.
    $generation = pg_page_cache_generation();
    $created = time();
    $file = pg_sitemap_cache_file();
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $entry = is_string($raw) ? pg_sitemap_cache_unpack($raw) : null;
    $state = pg_sitemap_cache_state($entry, $generation, VERSION, $created, PG_SITEMAP_CACHE_TTL);

    if ($state !== 'miss') {
        $kept = array('content' => $entry['content'], 'urls_exist' => $entry['meta']['urls_exist']);

        if ($state === 'fresh') {
            return $kept + array('cache' => 'hit');
        }

        if (!pg_page_cache_lock($file)) {
            return $kept + array('cache' => 'stale');
        }
    } elseif (!pg_page_cache_lock($file)) {
        // No copy yet and another request is drawing it: wait for that copy
        // instead of drawing the same file at the same time. Drawn here when
        // it does not come (the drawer stopped or took too long).
        $deadline = microtime(true) + PG_SITEMAP_CACHE_WAIT;
        $lock = $file . '.lock';
        while (microtime(true) < $deadline) {
            usleep(200000);
            clearstatcache(true, $file);
            $raw = is_file($file) ? @file_get_contents($file) : false;
            $entry = is_string($raw) ? pg_sitemap_cache_unpack($raw) : null;
            $state = pg_sitemap_cache_state($entry, $generation, VERSION, time(), PG_SITEMAP_CACHE_TTL);
            if ($state !== 'miss') {
                return array('content' => $entry['content'], 'urls_exist' => $entry['meta']['urls_exist'],
                    'cache' => ($state === 'fresh') ? 'hit' : 'stale');
            }
            clearstatcache(true, $lock);
            if (!is_file($lock)) break;
        }
    }

    $info = get_sitemap_info();

    pg_page_cache_write($file, pg_sitemap_cache_pack(array(
        'created' => $created,
        'generation' => $generation,
        'version' => VERSION,
        'urls_exist' => $info['urls_exist'],
    ), $info['content']));

    pg_page_cache_unlock();

    return $info + array('cache' => 'miss');
}

/**
 * The purge (pg_purge_caches()): the kept sitemap is deleted.
 *
 * @return bool whether there was one
 */
function pg_sitemap_cache_purge()
{
    $file = pg_sitemap_cache_file();

    return is_file($file) && @unlink($file);
}

/**
 * Whether IndexNow took a ping: it answers 200 or 202 for an accepted one.
 *
 * @param int $status HTTP status from pg_curl_run(), 0 when no answer came
 * @return bool
 */
function pg_indexnow_ping_accepted($status)
{
    return in_array((int) $status, array(200, 202), true);
}

/**
 * The reason text for a ping IndexNow did not take: the HTTP code it
 * answered with, or the cURL error when no answer came.
 *
 * @param array $answer pg_curl_run() result
 * @return string
 */
function pg_indexnow_ping_failure($answer)
{
    $status = (int) ($answer['status'] ?? 0);

    if ($status === 0) {
        return (string) ($answer['error'] ?? '');
    }

    return 'HTTP ' . $status;
}

/**
 * Whether a text is an IndexNow key: IndexNow's own format, 8 to 128
 * letters, digits and dashes. The key becomes a file name under the public
 * files directory (<key>.txt), so nothing else may reach the file system.
 *
 * @param string $key
 * @return bool
 */
function pg_indexnow_key_valid($key)
{
    return is_string($key) && (preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) === 1);
}

/**
 * A new random IndexNow key: 32 hexadecimal characters.
 *
 * @return string
 */
function pg_indexnow_key_new()
{
    return bin2hex(random_bytes(16));
}

/**
 * Whether the key's verification file is in the public files and holds
 * the key, as IndexNow's search engines read it.
 *
 * @param string $key
 * @return bool
 */
function pg_indexnow_key_file_ok($key)
{
    $key = trim((string) $key);

    if (!pg_indexnow_key_valid($key)) {
        return false;
    }

    $path = FILE_DIRECTORY_PATH . '/' . $key . '.txt';

    return is_file($path) && (trim((string) @file_get_contents($path)) === $key);
}

/**
 * Stores the IndexNow key (config.indexnow_key) and keeps its verification
 * file <key>.txt in the public files in step: the old key's file and its
 * Files row are removed when the key changes, the new one is written and
 * listed. An empty key removes the connection. A stored key that does not
 * fit the format is left alone rather than used as a path.
 *
 * @param string $new_key trimmed key, '' to remove it
 * @return bool false when the key does not fit the format (nothing written)
 */
function pg_indexnow_key_save($new_key)
{
    $new_key = trim((string) $new_key);

    if (($new_key !== '') && !pg_indexnow_key_valid($new_key)) {
        return false;
    }

    // Trimmed like the new key: a key once stored with spaces around it is
    // then recognised, and its file removed, when the key changes.
    $current_key = db("SELECT indexnow_key FROM config");
    $current_key = ($current_key !== null) ? trim((string) $current_key) : '';

    if (($current_key !== '') && ($current_key !== $new_key) && pg_indexnow_key_valid($current_key)) {
        $old_file_name = $current_key . '.txt';
        $old_file_path = FILE_DIRECTORY_PATH . '/' . $old_file_name;

        if (file_exists($old_file_path)) {
            @unlink($old_file_path);
        }

        pg_cloudflare_note_files(db_values("SELECT id FROM files WHERE name = '" . escape($old_file_name) . "'"));
        db("DELETE FROM files WHERE name = '" . escape($old_file_name) . "'");
    }

    if ($new_key !== '') {
        $new_file_name = $new_key . '.txt';
        $new_file_path = FILE_DIRECTORY_PATH . '/' . $new_file_name;

        $handle = @fopen($new_file_path, 'w');
        if ($handle) {
            fwrite($handle, $new_key);
            fclose($handle);
        }

        $target = array(
            'folder'      => (int) getPublicRootFolderId(),
            'description' => 'IndexNow verification key',
            'type'        => 'txt',
            'size'        => file_exists($new_file_path) ? (int) filesize($new_file_path) : 0,
            'design'      => 1,
            'user'        => (int) USER_ID,
        );

        $existing = db_item("SELECT name, folder, description, type, size, design, user
            FROM files WHERE name = '" . escape($new_file_name) . "' LIMIT 1");

        if (is_array($existing) && isset($existing['name'])) {
            // Updated only when a value differs.
            if (((int) $existing['folder'] !== $target['folder'])
                || ((string) $existing['description'] !== $target['description'])
                || ((string) $existing['type'] !== $target['type'])
                || ((int) $existing['size'] !== $target['size'])
                || ((int) $existing['design'] !== $target['design'])
                || ((int) $existing['user'] !== $target['user'])) {
                db("UPDATE files SET
                        folder = '" . $target['folder'] . "',
                        description = '" . escape($target['description']) . "',
                        type = '" . escape($target['type']) . "',
                        size = '" . $target['size'] . "',
                        design = '" . $target['design'] . "',
                        user = '" . $target['user'] . "',
                        timestamp = UNIX_TIMESTAMP()
                    WHERE name = '" . escape($new_file_name) . "'");
            }
        } else {
            db("INSERT INTO files (name, folder, description, type, size, design, user, timestamp)
                VALUES ('" . escape($new_file_name) . "', '" . $target['folder'] . "', '" . escape($target['description']) . "',
                    '" . escape($target['type']) . "', '" . $target['size'] . "', '" . $target['design'] . "', '" . $target['user'] . "', UNIX_TIMESTAMP())");
        }

        log_activity(
            lang(array('string' => 'IndexNow file ({var:1}) was synchronized', 'vars' => $new_file_name)),
            $_SESSION['sessionusername']
        );
    }

    db("UPDATE config SET
            indexnow_key = '" . escape($new_key) . "',
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    return true;
}

/**
 * Checks if the sitemap content has changed and securely pings IndexNow if necessary.
 * This unifies the sitemap check logic safely on the backend.
 *
 * @return bool True if sitemap hashed content changed and ping fired/attempted, false otherwise.
 */
function update_sitemap_and_ping()
{
    // Record that a check is being performed now. (We do it securely at the start to block recursion on failures).
    $query = "UPDATE config SET last_sitemap_check_timestamp = UNIX_TIMESTAMP()";
    mysqli_query(db::$con, $query);

    $sitemap_info = pg_sitemap_info_cached();

    if ($sitemap_info['urls_exist'] === true) {

        $sitemap_check_hash = md5($sitemap_info['content']);

        if ($sitemap_check_hash != LAST_SITEMAP_CHECK_HASH) {

            $sitemap_url = URL_SCHEME . HOSTNAME_SETTING . PATH . 'sitemap.xml';

            if (defined('INDEXNOW_KEY') && !empty(INDEXNOW_KEY)) {
                $indexnow_url = 'https://api.indexnow.org/indexnow';
                $post_data = json_encode([
                    "host" => HOSTNAME_SETTING,
                    "key" => INDEXNOW_KEY,
                    "urlList" => [$sitemap_url]
                ]);

                // pg_curl_run() sends this installation's User-Agent, goes
                // through PROXY_ADDRESS when set and applies pg_curl_tls().
                // Only 200 or 202 means IndexNow took the ping; 400, 403 (key
                // not valid), 422 (host and key do not match) and 429 refuse it.
                $answer = pg_curl_run('POST', $indexnow_url, array(
                    'body'            => $post_data,
                    'headers'         => array('Content-Type: application/json'),
                    'timeout'         => 10,
                    'connect_timeout' => 8,
                ));

                if (pg_indexnow_ping_accepted($answer['status'])) {
                    log_activity(lang('IndexNow ping sent successfully.'), '');
                } else {
                    log_activity(lang('IndexNow ping failed: ') . pg_indexnow_ping_failure($answer), '');
                }
            } else {
                log_activity(lang('IndexNow skipped: INDEXNOW_KEY not defined or empty.'), '');
            }

            log_activity(lang('daily sitemap.xml check detected updated sitemap.xml'), '');

            $query = "UPDATE config SET last_sitemap_check_hash = ?";
            db_q($query, array((string) $sitemap_check_hash));

            return true;
        }
    }

    return false;
}

function perf_monitor_init()
{
    if (defined('PERF_MONITOR') && PERF_MONITOR === false) {
        return;
    }

    // Skip CLI / cron contexts: no useful URL, and they distort percentile views.
    if (pg_command_line()) {
        return;
    }

    $sample_rate = defined('PERF_MONITOR_SAMPLE_RATE') ? (int) PERF_MONITOR_SAMPLE_RATE : 100;
    if ($sample_rate < 1) {
        return;
    }
    if ($sample_rate < 100 && mt_rand(1, 100) > $sample_rate) {
        return;
    }

    // Prefer REQUEST_TIME_FLOAT — PHP populates it before our code runs, so it captures
    // the true entry timestamp rather than "now, after init has already partially executed".
    // The value has to be positive to be usable. Some SAPIs expose the key
    // with a zero or empty value rather than omitting it, and isset() happily
    // returns true for that — the duration then comes out as the current unix
    // time in milliseconds, roughly 1.7 trillion, which MySQL silently clamps
    // to the column ceiling and which then poisons the hourly average for
    // good, because a summary row keeps what it was given.
    $start_time = (isset($_SERVER['REQUEST_TIME_FLOAT']) && (float) $_SERVER['REQUEST_TIME_FLOAT'] > 0)
        ? (float) $_SERVER['REQUEST_TIME_FLOAT']
        : microtime(true);

    $start_rusage = function_exists('getrusage') ? @getrusage() : null;

    $GLOBALS['perf_monitor'] = array(
        'start_time'   => $start_time,
        'start_rusage' => $start_rusage,
    );

    register_shutdown_function('perf_monitor_shutdown');
}

/**
 * Whether perf_monitor_shutdown() is on its first call and should put
 * itself at the end of the shutdown queue instead of recording now; marks
 * the state so the second call records.
 *
 * @param array $state $GLOBALS['perf_monitor']
 * @return bool
 */
function pg_perf_shutdown_defer(array &$state)
{
    if (!empty($state['deferred'])) {
        return false;
    }

    $state['deferred'] = true;

    return true;
}

function perf_monitor_shutdown()
{
    if (empty($GLOBALS['perf_monitor'])) {
        return;
    }

    // Run last. Registered by init.php before any other shutdown function, so
    // the first call only puts itself at the end of the queue: the session
    // can then be written and closed below without losing what a later
    // shutdown function puts into $_SESSION or does to it.
    if (pg_perf_shutdown_defer($GLOBALS['perf_monitor'])) {
        register_shutdown_function('perf_monitor_shutdown');
        return;
    }

    // Let go of the session before the database work. PHP writes and unlocks
    // the session only after every shutdown function, so a response already
    // finished below kept the lock through the insert and the sweep: the
    // next request of the same browser (toolbar.php, session_state.php,
    // consent_answer.php, a panel screen) waited in session_start() for a
    // page that had already answered, seconds when perf_stats was busy.
    if (function_exists('session_status') && (session_status() === PHP_SESSION_ACTIVE)) {
        @session_write_close();
    }

    // Flush the response before doing DB work, so logging never sits on the
    // user-visible path.
    //
    // Only PHP-FPM and LiteSpeed can (pg_finish_request()). Under mod_php, CGI
    // or IIS everything below runs BEFORE the response is
    // finished — the monitor then costs the visitor real milliseconds. Track
    // which case we are in so the expensive housekeeping can be skipped when
    // the visitor is still waiting.
    $flushed = pg_finish_request();

    if (!isset(db::$con) || !db::$con) {
        return;
    }

    // Site Settings switch. Checked here rather than in perf_monitor_init(),
    // which runs before the config row is read. Everything expensive is below
    // this line, so turning it off leaves only a few microseconds of timers.
    if (defined('PERF_MONITOR_ENABLED') && !PERF_MONITOR_ENABLED) {
        return;
    }

    $state = $GLOBALS['perf_monitor'];
    $now = microtime(true);
    $duration_ms = (int) round(($now - $state['start_time']) * 1000);

    // Sanity gate.
    //
    // A summary table cannot forget. One nonsensical duration is added into
    // total_ms and pushed into max_ms, and every average computed from that
    // bucket is wrong until the bucket ages out — which is exactly what
    // happened on a live install: a single bad measurement produced an
    // average of 595,400,352,033 ms and a peak of 4,294,967,295 ms, the
    // unsigned 32-bit ceiling.
    //
    // MySQL will not object. Strict mode is deliberately off in this codebase,
    // so an out-of-range value is clamped and a negative one is reinterpreted
    // as huge, both without an error. The check therefore has to happen here.
    //
    // An hour is far beyond any real request: PHP's own max_execution_time is
    // measured in seconds. Anything past it is a broken clock or a broken
    // start time, and the right answer is to record nothing rather than
    // something false.
    if ($duration_ms < 0 || $duration_ms > 3600000) {
        return;
    }

    $script_name = isset($_SERVER['SCRIPT_NAME']) ? basename($_SERVER['SCRIPT_NAME']) : '';

    // Scripts the operator does not want measured. api.php is excluded by
    // default: it is the internal AJAX endpoint, so every dashboard widget and
    // every autocomplete keystroke is one of its requests. Grouped under a
    // single name it sat at the top of every report while telling nobody
    // anything about which page is slow.
    $ignored = defined('PERF_MONITOR_IGNORE_SCRIPTS')
        ? PERF_MONITOR_IGNORE_SCRIPTS
        : 'api.php';

    if ($ignored !== '' && $script_name !== '') {
        foreach (preg_split('/[\s,;]+/', $ignored) as $ignored_script) {
            if ($ignored_script !== '' && strcasecmp($ignored_script, $script_name) === 0) {
                return;
            }
        }
    }

    // Same reasoning, cheaper to state: clamp rather than discard, because a
    // memory reading being odd is no reason to lose a good duration.
    $peak_memory_kb = (int) round(memory_get_peak_usage(true) / 1024);

    if ($peak_memory_kb < 0 || $peak_memory_kb > 16777216) {
        $peak_memory_kb = 0;
    }

    $cpu_user_ms = 0;
    $cpu_system_ms = 0;
    if (is_array($state['start_rusage']) && function_exists('getrusage')) {
        $end_rusage = @getrusage();
        if (is_array($end_rusage)) {
            $u = (($end_rusage['ru_utime.tv_sec'] - $state['start_rusage']['ru_utime.tv_sec']) * 1000)
               + (($end_rusage['ru_utime.tv_usec'] - $state['start_rusage']['ru_utime.tv_usec']) / 1000);
            $s = (($end_rusage['ru_stime.tv_sec'] - $state['start_rusage']['ru_stime.tv_sec']) * 1000)
               + (($end_rusage['ru_stime.tv_usec'] - $state['start_rusage']['ru_stime.tv_usec']) / 1000);
            if ($u >= 0 && $u <= 3600000) { $cpu_user_ms = (int) round($u); }
            if ($s >= 0 && $s <= 3600000) { $cpu_system_ms = (int) round($s); }
        }
    }

    // Backend vs frontend: router.php sets PHP_SETTINGS_UPDATED before including init.php,
    // so its presence means the request was routed (i.e. a public-facing page or asset).
    $area = defined('PHP_SETTINGS_UPDATED') ? 'frontend' : 'backend';

    $request_url = '';
    if (defined('REQUEST_URL')) {
        $request_url = REQUEST_URL;
    } elseif (isset($_SERVER['REQUEST_URI'])) {
        $request_url = $_SERVER['REQUEST_URI'];
    }

    $query_string = '';
    $qpos = strpos($request_url, '?');
    if ($qpos !== false) {
        $query_string = substr($request_url, $qpos + 1, 500);
        $request_url = substr($request_url, 0, $qpos);
    }
    if (strlen($request_url) > 510) {
        $request_url = substr($request_url, 0, 510);
    }

    $http_status = function_exists('http_response_code') ? (int) http_response_code() : 200;

    // Grouping label: the URL identifies a front-end page, the script name a
    // back-end screen.
    $label = ($area === 'frontend')
        ? ($request_url === '' || $request_url === '/' ? '[home]' : $request_url)
        : $script_name;

    // Anything that failed is grouped under its status code instead of its URL.
    //
    // Two reasons, and the second is the important one.
    //
    // A missing file is not a page. The rewrite rule sends any request whose
    // file does not exist to the router, so a stale asset reference or a
    // scanner probing /install/api.php runs the whole PHP stack and lands in
    // the report next to real pages, where it means nothing.
    //
    // More seriously, those URLs are chosen by whoever is making the request.
    // perf_stats keeps one row per label per hour, so a scanner walking a
    // hundred thousand paths would create a hundred thousand buckets an hour —
    // letting a stranger decide how large this table gets, which is precisely
    // what the summary design exists to prevent. Folding them into one label
    // keeps the signal (how many failures, and how slow they are to produce)
    // and caps the cost at a single row.
    //
    // The individual slow rows below still record the real URL, so a 404 that
    // is somehow taking seconds can still be traced.
    if ($http_status >= 400) {
        $label = '[' . $http_status . ']';
    }

    if (strlen($label) > 250) {
        $label = substr($label, 0, 250);
    }

    $slow_ms = defined('PERF_MONITOR_SLOW_MS') ? (int) PERF_MONITOR_SLOW_MS : 1000;
    $is_slow = ($slow_ms > 0 && $duration_ms >= $slow_ms) ? 1 : 0;

    // Read before anything below sends a statement of its own, so the count
    // is the request's and not the monitor's.
    $query_count = pg_perf_request_queries();

    // ── Every request: fold into an hourly bucket ────────────────────────
    //
    // One statement, and the table stops growing with traffic — the same
    // request an hour from now updates a different row, the same request a
    // minute from now updates this one. This is what replaces a million rows
    // of ordinary traffic that nobody was ever going to read individually.
    $hour_start = $now - ((int) $now % 3600);

    // Which record this measurement belongs to, resolved while the process
    // that rendered it is still alive. The SEO score joins on this; without
    // it the report would have to turn a URL back into a record, and
    // '/katalog/urun-adi' turns into the catalog detail template rather than
    // into the product, which would file every product under one page.
    //
    // Only for front-end requests that succeeded. A back-end screen is not a
    // scored record, and a failure has already been folded into a '[404]'
    // label that no longer identifies anything.
    $entity_type = '';
    $entity_id = 0;

    // Probed once, and only where the answer can change anything: a back-end
    // screen is not a scored record and a failure has already been folded into
    // a '[404]' label that identifies nothing. Under mod_php, CGI and IIS
    // the answer cannot leave first, so everything here still runs while
    // the visitor waits - a metadata round trip on every request would be new
    // cost on the public path for no answer.
    $has_entity_columns = false;

    if (($area === 'frontend') && ($http_status < 400)) {

        $has_entity_columns = pg_perf_stats_has_entity();
        $entity = pg_measured_entity();
        $entity_type = $entity['type'];
        $entity_id = (int) $entity['id'];
    }

    // The record is part of the bucket key, not just a column on it.
    //
    // One label does not always mean one record. '[home]' is shared by every
    // page carrying page_home, and get_page.php picks between them at random
    // by design. A catalogue reached as '/urun-detay?pid=5' has its query
    // string stripped, so every product behind it shares one label. Storing
    // the identity as a plain column would hand the whole bucket to whichever
    // record happened to be rendered first that hour and quietly credit one
    // page with another page's timings.
    //
    // This does not widen the cost problem the summary design exists to solve.
    // A label already carries whatever cardinality it had: a '[404]' never
    // carries a record at all, and the page types that accept a trailing path
    // segment (system layouts, catalog and catalog detail) were already
    // producing one label per requested path before this change, all of them
    // resolving to the same record. What the record adds is one bucket per
    // record behind a shared label, which is bounded by the site's own content
    // - the same bound visitor_content_hourly already accepts.
    // PERF_MONITOR_MAX_ROWS remains the backstop for the paths that were
    // unbounded to begin with.
    // Only split the bucket when the identity can actually be written. Before
    // the upgrade has run there is nowhere to record which record a bucket
    // belongs to, so splitting would produce indistinguishable rows and spend
    // the row cap several times faster for no benefit at all.
    $bucket_key = $has_entity_columns
        ? sha1($area . '|' . $label . '|' . $entity_type . '|' . $entity_id)
        : sha1($area . '|' . $label);

    $sql_entity_columns = '';
    $sql_entity_values = '';

    if ($has_entity_columns) {
        $sql_entity_columns = ', entity_type, entity_id';
        $sql_entity_values = ", ?, " . (int) $entity_id;
    }

    // The query counts, once the upgrade has added their columns; until then
    // the INSERT stays as it was.
    $sql_query_columns = '';
    $sql_query_values = '';
    $sql_query_update = '';

    if (pg_perf_stats_has_queries()) {
        $sql_query_columns = ', total_queries, max_queries';
        $sql_query_values = ', ' . (int) $query_count . ', ' . (int) $query_count;
        $sql_query_update = ',
            total_queries = total_queries + ' . (int) $query_count . ',
            max_queries  = GREATEST(max_queries, ' . (int) $query_count . ')';
    }

    $values = array((string) $bucket_key, (string) $label, (string) $area);

    if ($has_entity_columns) {
        $values[] = (string) $entity_type;
    }

    // The counters are PHP ints written inline; only the texts are bound.
    db_q(
        "INSERT INTO perf_stats
            (bucket_key, hour_start, label, area, hits, slow_hits,
             total_ms, min_ms, max_ms, total_kb, max_kb, total_cpu_ms" . $sql_entity_columns . $sql_query_columns . ")
         VALUES
            (?, " . (int) $hour_start . ",
             ?, ?, 1, " . $is_slow . ",
             " . $duration_ms . ", " . $duration_ms . ", " . $duration_ms . ",
             " . $peak_memory_kb . ", " . $peak_memory_kb . ",
             " . ($cpu_user_ms + $cpu_system_ms) . $sql_entity_values . $sql_query_values . ")
         ON DUPLICATE KEY UPDATE
            hits         = hits + 1,
            slow_hits    = slow_hits + " . $is_slow . ",
            total_ms     = total_ms + " . $duration_ms . ",
            min_ms       = LEAST(min_ms, " . $duration_ms . "),
            max_ms       = GREATEST(max_ms, " . $duration_ms . "),
            total_kb     = total_kb + " . $peak_memory_kb . ",
            max_kb       = GREATEST(max_kb, " . $peak_memory_kb . "),
            total_cpu_ms = total_cpu_ms + " . ($cpu_user_ms + $cpu_system_ms) . $sql_query_update,
        $values
    );

    // ── Slow requests only: keep the full detail ─────────────────────────
    //
    // A summary tells you a page is slow; it cannot tell you which request
    // took 101 seconds or who made it. These rows are rare by construction —
    // on a site averaging 48 ms, almost nothing crosses the threshold — so
    // they cost little and carry the parameters, address and client that make
    // the outlier investigable.
    if ($is_slow) {
        $method = isset($_SERVER['REQUEST_METHOD']) ? substr($_SERVER['REQUEST_METHOD'], 0, 8) : 'GET';
        $is_ajax = (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ? 1 : 0;
        $user_id = (defined('USER_ID') && USER_ID !== '') ? (int) USER_ID : 0;

        $ip_address = function_exists('waf_client_ip')
            ? waf_client_ip()
            : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

        $user_agent = isset($_SERVER['HTTP_USER_AGENT'])
            ? substr($_SERVER['HTTP_USER_AGENT'], 0, 250)
            : '';

        $has_query_count = pg_schema_has('perf_log', 'query_count');

        db_q(
            "INSERT INTO perf_log
                (request_url, query_string, script_name, area, method, http_status,
                 duration_ms, peak_memory_kb, cpu_user_ms, cpu_system_ms,
                 ip_address, user_agent, user_id, is_ajax, log_timestamp" . ($has_query_count ? ", query_count" : "") . ")
             VALUES (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                UNIX_TIMESTAMP()" . ($has_query_count ? ",
                ?" : "") . "
            )",
            array_merge(array(
                (string) $request_url,
                (string) $query_string,
                (string) $script_name,
                (string) $area,
                (string) $method,
                (int) $http_status,
                (int) $duration_ms,
                (int) $peak_memory_kb,
                (int) $cpu_user_ms,
                (int) $cpu_system_ms,
                (string) $ip_address,
                (string) $user_agent,
                (int) $user_id,
                (int) $is_ajax), ($has_query_count ? array((int) $query_count) : array()))
        );
    }

    // ── Housekeeping ─────────────────────────────────────────────────────
    //
    // Only when the response has already been flushed. A DELETE is the most
    // expensive thing this function can do, and on a server where we could not
    // flush first it would land squarely on the visitor's wait.
    if (!$flushed) {
        return;
    }

    if (mt_rand(1, 200) !== 1) {
        return;
    }

    $retention = defined('PERF_MONITOR_RETENTION_DAYS') ? (int) PERF_MONITOR_RETENTION_DAYS : 30;

    if ($retention > 0) {
        $cutoff = time() - ($retention * 86400);
        db_q("DELETE FROM perf_stats WHERE hour_start < ? LIMIT 2000", array((int) $cutoff));
        db_q("DELETE FROM perf_log WHERE log_timestamp < ? LIMIT 1000", array((int) $cutoff));
    }

    // Row cap as a backstop. Both tables are bounded by design now, but a site
    // with very high URL cardinality can still accumulate buckets faster than
    // retention removes them.
    $max_rows = defined('PERF_MONITOR_MAX_ROWS') ? (int) PERF_MONITOR_MAX_ROWS : 200000;

    if ($max_rows > 0) {
        $oldest = db_q(
            "SELECT hour_start FROM perf_stats ORDER BY hour_start DESC LIMIT 1 OFFSET ?", array((int) $max_rows));

        if ($oldest && @mysqli_num_rows($oldest)) {
            $row = @mysqli_fetch_assoc($oldest);
            db_q(
                "DELETE FROM perf_stats WHERE hour_start <= ? LIMIT 5000", array((int) $row['hour_start']));
        }
    }
}

/**
 * A text without its tags. A "<" that opens no tag (followed by no letter,
 * "/", "!" or "?") is text and stays, as it does in HTML: strip_tags() alone
 * takes "<3 you" or "<12" and everything after it. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_text_without_tags($text)
{
    $text = str_replace("\x01", '', (string) $text);

    // Again until nothing changes: taking "<b>" out of "<<b>i>" leaves "<i>".
    for ($pass = 0; $pass < 10; $pass++) {
        $kept = str_replace("\x01", '<', strip_tags((string) preg_replace('/<(?![a-zA-Z\/!?])/', "\x01", $text)));

        if ($kept === $text) {
            return $text;
        }

        $text = $kept;
    }

    return strip_tags($text);
}

/**
 * Plain text for a <title> or a meta description made from a catalog field:
 * tags and entities gone, white space folded, and when $max is given cut at
 * a word before $max characters with an ellipsis.
 *
 * @param string $html
 * @param int    $max  0 for no limit
 * @return string
 */
function pg_sw_item_text($html, $max = 0)
{
    $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', (string) $html);
    $text = html_entity_decode(pg_text_without_tags(preg_replace('~<\s*(br|/p|/div|/li|/h[1-6])\b[^>]*>~i', ' $0', (string) $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('~[\s\x{00A0}]+~u', ' ', (string) $text));

    $max = (int) $max;

    if (($max > 1) && (mb_strlen($text, 'UTF-8') > $max)) {
        $cut = mb_substr($text, 0, $max - 1, 'UTF-8');

        // Back to the last whole word, unless the cut already ends one or
        // that would throw away more than half of the text.
        if (mb_substr($text, $max - 1, 1, 'UTF-8') !== ' ') {
            $space = mb_strrpos($cut, ' ', 0, 'UTF-8');

            if (($space !== false) && ($space >= ($max * 0.5))) {
                $cut = mb_substr($cut, 0, $space, 'UTF-8');
            }
        }

        $text = rtrim($cut, " ,.;:-") . "\u{2026}";
    }

    return $text;
}

/**
 * Whether a designed page answers for a record under its name
 * (/<page>/<name>): the record's form has pretty URLs on, and no catalog
 * widget on the page reads that part of the address. Beside one that does,
 * the name answers 404 and the record's address is the one with its
 * reference code.
 *
 * @param int $page_id      the page that shows the record
 * @param int $form_page_id the record's form
 * @return bool
 */
function pg_sw_record_named_on_page($page_id, $form_page_id)
{
    return pg_sw_form_pretty_urls($form_page_id) && !pg_sw_catalog_reads_segment(pg_sw_page_widgets($page_id));
}

/**
 * The item a page built in the visual editor shows through a system widget
 * when its address names one, so that the page is that item's page: a
 * product or a select-type product group on a Catalog Detail widget
 * (/<page>/<address>, or ?pid= for a product), a product group a Catalog
 * widget drills down to (/<page>/<address>, or ?cat=<address> on the home
 * page), a record on a Form Item View widget (?r=, or /<page>/<name> when
 * the page answers for its name, pg_sw_record_named_on_page()). Beside a
 * catalog widget the address is the group's or product's it names, else the
 * record's. Last, one date of an event on a Calendar Event widget (?id=, with
 * &recurrence_number= for a later date of a repeating one). The item is
 * resolved the way the widgets resolve it. null when the page shows no item of its own:
 * the bare page, an address that names nothing, the widget's own root group,
 * a record the visitor may not see, a date that does not take place.
 *
 * @param int    $page_id
 * @param string $page_name
 * @param bool   $home      the page is the site's home page
 * @return array|null type (product | product_group | record |
 *                    calendar_event), id (a
 *                    product's only), path (from
 *                    PATH, encoded), query ('' or '?…', encoded), title,
 *                    description (plain text, '' when the item has none),
 *                    image_name; title_typed and description_typed (not for
 *                    a record): the item's own title or meta description,
 *                    not one made from its content
 */
function pg_sw_page_item($page_id, $page_name, $home = false)
{
    static $cache = array();

    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return null;
    }

    // Keyed by the request's item address as well: the search index draws
    // one record after another on the same page in one process.
    $cache_key = $page_id;

    foreach (array('page', 'r', 'cat', 'pid', 'id', 'recurrence_number') as $cache_name) {
        $cache_key .= '|' . ((isset($_GET[$cache_name]) && is_scalar($_GET[$cache_name])) ? (string) $_GET[$cache_name] : '');
    }

    if (array_key_exists($cache_key, $cache)) {
        return $cache[$cache_key];
    }

    if (count($cache) >= 256) {
        $cache = array();
    }

    $cache[$cache_key] = null;

    // The segment after the page name, decoded the way the widgets decode it.
    $full = isset($_GET['page']) ? (string) $_GET['page'] : '';
    $slash = mb_strpos($full, '/', 0, 'UTF-8');
    $segment = '';

    if ($slash !== false) {
        $segment = mb_substr($full, $slash + 1, null, 'UTF-8');
        $next = mb_strpos($segment, '/', 0, 'UTF-8');

        if ($next !== false) {
            $segment = mb_substr($segment, 0, $next, 'UTF-8');
        }

        $segment = urldecode(trim($segment));
    }

    if (strlen($segment) > 200) {
        $segment = '';
    }

    $base = PATH . encode_url_path($page_name);
    $group_columns = "id, address_name, short_description, full_description, name, title, meta_description, image_name";

    $group_item = function ($group, $path, $query) {
        $title = trim((string) $group['title']);

        if ($title === '') {
            $title = pg_sw_item_text($group['short_description']);
        }

        if ($title === '') {
            $title = trim((string) $group['name']);
        }

        $description = trim((string) $group['meta_description']);

        if ($description === '') {
            $description = pg_sw_item_text($group['full_description'], 160);
        }

        return array(
            'type'        => 'product_group',
            'path'        => $path,
            'query'       => $query,
            'title'       => $title,
            'description' => $description,
            'title_typed'       => (trim((string) $group['title']) !== ''),
            'description_typed' => (trim((string) $group['meta_description']) !== ''),
            'image_name'  => (string) $group['image_name'],
        );
    };

    // The listing widget takes the address before a detail widget on the
    // same page, as the page's feed and structured data do.
    $listing = _pg_find_system_widget_on_page($page_id, 'catalog_listing');

    if ($listing) {
        // The home page is asked for a group with ?cat= at the site root,
        // like the widget; under its own name it takes the segment too.
        $address = (($segment === '') && $home && isset($_GET['cat']) && is_scalar($_GET['cat'])) ? trim((string) $_GET['cat']) : $segment;

        // Beside a record view that reads the segment it is a record's name,
        // never a group's.
        if (($segment !== '') && pg_sw_record_reads_segment(pg_sw_page_widgets($page_id))) {
            $address = '';
        }

        $group = (($address !== '') && (strlen($address) <= 200))
            ? db_item("SELECT $group_columns FROM product_groups WHERE address_name = '" . e($address) . "' AND enabled = 1 LIMIT 1")
            : null;
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

        // A group that only pages closed to the visitor list is not there.
        if (is_array($group) && pg_catalog_group_closed($group['id'])) {
            $group = null;
        }

        // The widget's own group is what the bare page already shows.
        if (is_array($group) && ((int) $group['id'] !== (int) $listing['product_group_id'])) {
            return $cache[$cache_key] = $home
                ? $group_item($group, PATH, '?cat=' . rawurlencode((string) $group['address_name']))
                : $group_item($group, $base . '/' . encode_url_path((string) $group['address_name']), '');
        }
    }

    $detail = ($home || $listing) ? null : _pg_find_system_widget_on_page($page_id, 'catalog_item_view');
    $by_pid = ($segment === '') && isset($_GET['pid']) && ((int) $_GET['pid'] > 0);

    // Without a product in the address the page may still show a record.
    if ($detail && (($segment !== '') || $by_pid)) {
        pg_widget_load('catalog');
        $product = _pg_catalog_item_resolve_product($detail['product_group_id']);

        if (!is_array($product)) {
            return null;
        }

        // An address that is not the product's own is a select-type group:
        // the widget shows that group's first product for it.
        if (($segment !== '') && (mb_strtolower((string) $product['address_name'], 'UTF-8') !== mb_strtolower($segment, 'UTF-8'))) {
            $group = db_item("SELECT $group_columns FROM product_groups
                              WHERE address_name = '" . e($segment) . "' AND enabled = 1 AND display_type = 'select' LIMIT 1");

            return $cache[$cache_key] = is_array($group)
                ? $group_item($group, $base . '/' . encode_url_path((string) $group['address_name']), '')
                : null;
        }

        $title = trim((string) $product['title']);

        if ($title === '') {
            $title = pg_sw_item_text($product['short_description']);
        }

        // Without a Product Name the page would be titled by its page alone.
        if ($title === '') {
            $title = trim((string) $product['name']);
        }

        $description = trim((string) $product['meta_description']);

        if ($description === '') {
            $description = pg_sw_item_text($product['full_description'], 160);
        }

        // A product without an address is reached by its id alone.
        $address = (string) $product['address_name'];

        return $cache[$cache_key] = array(
            'type'        => 'product',
            'id'          => (int) $product['id'],
            'path'        => ($address !== '') ? $base . '/' . encode_url_path($address) : $base,
            'query'       => ($address !== '') ? '' : '?pid=' . (int) $product['id'],
            'title'       => $title,
            'description' => $description,
            'title_typed'       => (trim((string) $product['title']) !== ''),
            'description_typed' => (trim((string) $product['meta_description']) !== ''),
            'image_name'  => (string) $product['image_name'],
        );
    }

    if (!$home && function_exists('pg_sw_record_comment_context') && isset($_GET['r']) && is_scalar($_GET['r']) && (trim((string) $_GET['r']) !== '')) {
        $context = pg_sw_record_comment_context($page_id, 0);

        if (is_array($context) && !empty($context['visible']) && is_array($context['form'])) {
            // A record the page answers for under its name is canonical
            // there (/<page>/<name>), however it was asked for.
            $address = pg_sw_record_named_on_page($page_id, $context['custom_form_page_id'])
                ? trim((string) $context['form']['address_name']) : '';

            return $cache[$cache_key] = array(
                'type'        => 'record',
                'path'        => ($address !== '') ? $base . '/' . encode_url_path($address) : $base,
                'query'       => ($address !== '') ? '' : '?r=' . rawurlencode((string) $context['form']['reference_code']),
                'title'       => '',
                'description' => '',
                'image_name'  => '',
            );
        }
    }

    $event_id = (isset($_GET['id']) && is_scalar($_GET['id'])) ? (int) $_GET['id'] : 0;

    if (($event_id > 0) && _pg_find_system_widget_on_page($page_id, 'calendar_event_view')
        && pg_sw_calendar_event_page_allows($page_id, $event_id)
    ) {
        $number = (isset($_GET['recurrence_number']) && is_scalar($_GET['recurrence_number'])) ? max(0, (int) $_GET['recurrence_number']) : 0;
        $event = get_calendar_event($event_id, $number);

        if (is_array($event) && ((int) $event['published'] === 1) && pg_calendar_event_occurrence_takes_place($event, $number)) {
            // An event that takes place once has one address, whatever
            // number the address carries.
            $later = ($number > 0) && ((int) $event['recurrence'] === 1);
            $description = pg_sw_item_text($event['short_description'], 160);

            if ($description === '') {
                $description = pg_sw_item_text($event['full_description'], 160);
            }

            return $cache[$cache_key] = array(
                'type'        => 'calendar_event',
                'path'        => $home ? PATH : $base,
                'query'       => '?id=' . $event_id . ($later ? '&recurrence_number=' . $number : ''),
                'title'       => trim((string) $event['name']),
                'description' => $description,
                'image_name'  => '',
            );
        }
    }

    return null;
}

/**
 * The pages the SEO summary of the Pages screen (view_pages.php) counts, as
 * the lists it links to leave them: archived folders and the Recycle Bin left
 * out. Each row carries `public` (its folder's access type is public, read
 * once per folder), as pg_seo_pages_summary() takes it, and seo_score for
 * pg_seo_pages_average(). The dashboard's SEO health card reads the same rows,
 * so both count alike. Only call it once pg_seo_schema_ready() answers true.
 *
 * @return array[]
 */
function pg_seo_pages_summary_rows()
{
    $rows = db_items(
        "SELECT
            page.page_folder,
            page.sitemap,
            page.page_search,
            page.seo_score,
            page.seo_flags,
            page.seo_checked_at,
            page.seo_analysis_current
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE ((folder.folder_archived = '0') OR (folder.folder_archived IS NULL))" . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false));

    $public = array();

    foreach ((array) $rows as $key => $row) {
        $folder_id = (int) $row['page_folder'];

        if (!isset($public[$folder_id])) {
            $public[$folder_id] = (get_access_control_type($folder_id) == 'public');
        }

        $rows[$key]['public'] = $public[$folder_id];
    }

    return (array) $rows;
}

// A scored page or record under this score counts as critical on the
// dashboard's Average SEO score tile.
if (!defined('PG_SEO_CRITICAL_SCORE')) {
    define('PG_SEO_CRITICAL_SCORE', 30);
}

/**
 * The average SEO score of the scored pages among $rows: the ones the "SEO
 * Score Not Calculated" filter does not list (scored, and not marked stale
 * by a change since). Pure.
 *
 * Scored rows under PG_SEO_CRITICAL_SCORE are counted as critical.
 *
 * @param array $rows pg_seo_pages_summary_rows(), with scored record rows
 * @return array array('average' => rounded score or null when none is scored,
 *               'scored' => how many pages it averages,
 *               'critical' => how many of them score under 30)
 */
function pg_seo_pages_average($rows)
{
    $sum = 0;
    $scored = 0;
    $critical = 0;

    foreach ((array) $rows as $row) {
        if (((int) ($row['seo_checked_at'] ?? 0) == 0)
            || (isset($row['seo_analysis_current']) && ((string) $row['seo_analysis_current'] === '0'))) {
            continue;
        }

        $score = (int) ($row['seo_score'] ?? 0);
        $sum += $score;
        $scored++;

        if ($score < PG_SEO_CRITICAL_SCORE) {
            $critical++;
        }
    }

    return array('average' => ($scored > 0) ? (int) round($sum / $scored) : null, 'scored' => $scored, 'critical' => $critical);
}

/**
 * The counts of the SEO summary on the Pages screen (view_pages.php), each
 * under the condition of the list filter it links to. $rows are the pages
 * that list shows (archived ones already left out), each with sitemap,
 * page_search, seo_flags, seo_checked_at and `public` (its folder's access
 * type is public). The site map counts read public pages only, as their
 * lists and sitemap.xml do; the others read every page.
 *
 * @param array $rows
 * @return array<string, int>
 */
function pg_seo_pages_summary($rows)
{
    $summary = array(
        'in_sitemap'             => 0,
        'sitemap_no_title'       => 0,
        'sitemap_no_description' => 0,
        'in_search'              => 0,
        'search_weak_keywords'   => 0,
        'not_calculated'         => 0,
        'no_h1'                  => 0,
        'img_no_alt'             => 0,
    );

    foreach ((array) $rows as $row) {
        $flags = (int) ($row['seo_flags'] ?? 0);

        if (((int) ($row['sitemap'] ?? 0) == 1) && !empty($row['public'])) {
            $summary['in_sitemap']++;

            // Bit 1 marks a missing title, bit 32 a missing description.
            if ($flags & 1) {
                $summary['sitemap_no_title']++;
            }

            if ($flags & 32) {
                $summary['sitemap_no_description']++;
            }
        }

        if ((int) ($row['page_search'] ?? 0) == 1) {
            $summary['in_search']++;

            // Bits 512 and 1024 mark missing and thin keywords.
            if ($flags & 1536) {
                $summary['search_weak_keywords']++;
            }
        }

        // Never scored, or marked stale by a change since the last score:
        // the rows the "SEO Score Not Calculated" filter lists.
        if (((int) ($row['seo_checked_at'] ?? 0) == 0)
            || (isset($row['seo_analysis_current']) && ((string) $row['seo_analysis_current'] === '0'))) {
            $summary['not_calculated']++;
        }

        if ($flags & 131072) {
            $summary['no_h1']++;
        }

        if ($flags & 524288) {
            $summary['img_no_alt']++;
        }
    }

    return $summary;
}

/**
 * The page types sitemap.xml lists (get_sitemap_info()). Every other type is
 * an action, an account or checkout step, an error answer or a page that
 * shows one item only through its address, and is never listed bare.
 *
 * @return string[]
 */
function pg_sitemap_page_types()
{
    return array(
        'standard',
        'folder view',
        'photo gallery',
        'custom form',
        'form list view',
        'form view directory',
        'calendar view',
        'catalog',
        'express order',
        'order form',
        'shopping cart',
        'search results',
    );
}

/**
 * Whether the filters of a legacy form list view (form_list_view_filters
 * rows) compare a field with the viewer: no fixed value and the dynamic value
 * 'viewer' or 'viewers email address'. Such a list shows each visitor other
 * records (none when nobody is signed in), so the sitemap, kept for every
 * visitor and drawn by whoever asks first, lists none of them. The designed
 * lists' twin is pg_sw_filters_compare_viewer(). Pure.
 *
 * @param array $filters form_list_view_filters rows
 * @return bool
 */
function pg_sitemap_legacy_filters_compare_viewer($filters)
{
    if (!is_array($filters)) {
        return false;
    }

    foreach ($filters as $filter) {
        if (!is_array($filter)) {
            continue;
        }

        $value = isset($filter['value']) ? (string) $filter['value'] : '';
        $dynamic = isset($filter['dynamic_value']) ? (string) $filter['dynamic_value'] : '';

        if (($value === '') && (($dynamic === 'viewer') || ($dynamic === 'viewers email address'))) {
            return true;
        }
    }

    return false;
}

/**
 * The address sitemap.xml lists for an item under a legacy catalog page: a
 * browse product group under the catalog page, a select product group or a
 * product under its catalog detail page. An item with no address name has no
 * address of its own (the bare page shows no item), so it is left out.
 *
 * @param array  $item              a get_catalog_items_for_sitemap() item
 * @param string $path              the site path (PATH)
 * @param string $catalog_page_name the catalog page
 * @param string $detail_page_name  its catalog detail page
 * @return string the path, not HTML-escaped, or '' when it is not listed
 */
function pg_sitemap_catalog_item_path($item, $path, $catalog_page_name, $detail_page_name)
{
    $address_name = isset($item['address_name']) ? (string) $item['address_name'] : '';

    if ($address_name === '') {
        return '';
    }

    $browse = isset($item['type'], $item['display_type'])
        && ($item['type'] == 'product_group') && ($item['display_type'] == 'browse');

    return $path . encode_url_path((string) ($browse ? $catalog_page_name : $detail_page_name)) . '/' . encode_url_path($address_name);
}

// The most addresses one sitemap file may hold (sitemaps.org); a search
// engine refuses a larger file as a whole.
define('PG_SITEMAP_URL_LIMIT', 50000);

// The most bytes one sitemap file may hold uncompressed (sitemaps.org,
// 50 MB); a search engine refuses a larger file as a whole.
define('PG_SITEMAP_BYTE_LIMIT', 52428800);

/**
 * The first $limit <url> entries of the sitemap's entries, as
 * get_sitemap_info() writes them (each opens with "    <url>" on its own
 * line). The pages come first there, then the items behind them, so a site
 * with more addresses than one file holds keeps its pages. Pure.
 *
 * @param string $urls  the entries, without <urlset>
 * @param int    $limit
 * @return string
 */
function pg_sitemap_cap_urls($urls, $limit)
{
    $urls = (string) $urls;
    $limit = max(0, (int) $limit);
    $offset = 0;

    for ($n = 0; $n <= $limit; $n++) {
        $at = strpos($urls, '    <url>', $offset);

        if ($at === false) {
            return $urls;
        }

        if ($n === $limit) {
            return (string) substr($urls, 0, $at);
        }

        $offset = $at + 9;
    }

    return $urls;
}

/**
 * Whether a page's own canonical address (page.canonical_url) names another
 * address than the one sitemap.xml would list for it. Such a page tells the
 * search engines that the other address is the one to index, so listing its
 * own address beside it sends them two answers. Read the way
 * get_page_content() draws the canonical link (pg_page_canonical_href()): a
 * stored value that no longer passes the check is ignored there, and here.
 * Pure.
 *
 * @param string|null $stored page.canonical_url
 * @param string      $base   URL_SCHEME . HOSTNAME_SETTING
 * @param string      $own    the page's own address, unescaped
 * @return bool
 */
function pg_sitemap_canonical_elsewhere($stored, $base, $own)
{
    if (((string) $stored === '') || !function_exists('pg_page_canonical_href')) {
        return false;
    }

    $href = pg_page_canonical_href((string) $stored, $base);

    return ($href !== '') && ($href !== (string) $own);
}

/**
 * Where sitemap.xml lists an item a Catalog widget reaches: a browse product
 * group under the widget's own page ('listing'), a select product group or a
 * product under the page of its Catalog Detail widget ('detail'), nothing
 * ('') for an item with no address name. The home page shows a group only
 * through ?cat=, and beside a record view that reads the address
 * (pg_sw_record_reads_segment()) a group's address answers 404, so a Catalog
 * widget there lists no group of its own; its products still open on the
 * detail page, which is their address. Pure.
 *
 * @param array $item        a get_catalog_items_for_sitemap() item
 * @param bool  $groups_shut whether the widget's page opens no group by address
 * @return string 'listing', 'detail' or ''
 */
function pg_sitemap_widget_catalog_item_target($item, $groups_shut)
{
    if (!isset($item['address_name']) || ((string) $item['address_name'] === '')) {
        return '';
    }

    $browse = isset($item['type'], $item['display_type'])
        && ($item['type'] == 'product_group') && ($item['display_type'] == 'browse');

    if ($browse) {
        return $groups_shut ? '' : 'listing';
    }

    return 'detail';
}

/**
 * The system widgets that make a page built in the visual editor one of the
 * page types sitemap.xml leaves out, so that page is not listed either: the
 * widget standing in for each such legacy type ($page_type_widgets, from
 * pg_sw_page_type_widgets()), the error page, and the detail widgets that
 * show a record or a product only through the address (the records and
 * products themselves are listed under their own addresses).
 *
 * @param array         $page_type_widgets legacy page type => widget type
 * @param string[]|null $listed            the page types the list keeps;
 *                                         null for pg_sitemap_page_types()
 * @return string[]
 */
function pg_sitemap_unlisted_widget_types($page_type_widgets, $listed = null)
{
    $listed = ($listed === null) ? pg_sitemap_page_types() : array_map('strval', (array) $listed);
    $types = array('error_page', 'form_item_view', 'catalog_item_view');

    foreach ((array) $page_type_widgets as $page_type => $widget_type) {
        if (!in_array((string) $page_type, $listed, true)) {
            $types[] = (string) $widget_type;
        }
    }

    return array_values(array_unique($types));
}

/**
 * sitemap.xml with the stylesheet a browser draws it with: an xml-stylesheet
 * instruction right after the XML declaration. A browser shows the XML tree
 * of a sitemap only while no element in it is an XHTML one; the hreflang
 * alternates (xhtml:link) turn the tree into run-together text. CSS rather
 * than XSL, because browsers are taking XSLT out (Chrome stops running it in
 * version 158) while CSS on XML stays. Search engines skip the instruction.
 *
 * @param string $xml  the sitemap
 * @param string $href the stylesheet's address, unescaped
 * @return string
 */
function pg_sitemap_add_stylesheet($xml, $href)
{
    $xml = (string) $xml;

    if (strpos($xml, '<?xml-stylesheet') !== false) {
        return $xml;
    }

    $instruction = '<?xml-stylesheet type="text/css" href="' . htmlspecialchars((string) $href, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"?>';

    // Nothing may come before the declaration, so the instruction follows it.
    if (preg_match('/^<\?xml\s[^?]*\?>(\r?\n)?/', $xml, $match)) {
        return rtrim($match[0], "\r\n") . "\n" . $instruction . "\n" . substr($xml, strlen($match[0]));
    }

    return $instruction . "\n" . $xml;
}

/**
 * A text as a CSS string literal, quotes included.
 *
 * @param string $text
 * @return string
 */
function pg_sitemap_css_string($text)
{
    return '"' . str_replace(array('\\', '"', "\r", "\n"), array('\\\\', '\\"', '', '\\A '), (string) $text) . '"';
}

/**
 * The stylesheet pg_sitemap_add_stylesheet() names: the addresses as a
 * numbered list, each with its date, priority and language alternates, in
 * light and dark. CSS can only add words through content, so the labels come
 * in translated.
 *
 * @param array $labels title, note, count, lastmod, priority
 * @return string
 */
function pg_sitemap_stylesheet_css($labels)
{
    $label = function ($key) use ($labels) {
        return pg_sitemap_css_string(isset($labels[$key]) ? $labels[$key] : '');
    };

    return '@namespace url(http://www.sitemaps.org/schemas/sitemap/0.9);
@namespace xhtml url(http://www.w3.org/1999/xhtml);

/* The document element is the urlset: it is the page. */
urlset {
    display: block;
    margin: 0;
    padding: 32px 16px 40px;
    color-scheme: light dark;
    background: #f6f8fa;
    color: #1f2328;
    font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    counter-reset: pg-sitemap-url;
}

urlset::before {
    content: ' . $label('title') . ';
    display: block;
    max-width: 960px;
    margin: 0 auto 16px;
    font-size: 22px;
    font-weight: 600;
}

/* After the last address the counter holds the total. */
urlset::after {
    content: ' . $label('count') . ' " " counter(pg-sitemap-url) "\A" ' . $label('note') . ';
    display: block;
    max-width: 960px;
    margin: 16px auto 0;
    white-space: pre-wrap;
    font-size: 12px;
    color: #59636e;
}

url {
    display: block;
    position: relative;
    box-sizing: border-box;
    max-width: 960px;
    margin: 0 auto;
    padding: 10px 16px 10px 56px;
    background: #ffffff;
    border: 1px solid #d1d9e0;
    border-top-width: 0;
    counter-increment: pg-sitemap-url;
}

url:first-of-type {
    border-top-width: 1px;
    border-radius: 8px 8px 0 0;
}

url:last-of-type {
    border-radius: 0 0 8px 8px;
}

url:only-of-type {
    border-radius: 8px;
}

url::before {
    content: counter(pg-sitemap-url);
    position: absolute;
    top: 10px;
    left: 12px;
    width: 32px;
    text-align: right;
    color: #818b98;
    font-variant-numeric: tabular-nums;
}

loc {
    display: block;
    color: #0969da;
    font-weight: 600;
    overflow-wrap: anywhere;
}

lastmod,
priority {
    display: inline-block;
    margin: 2px 16px 0 0;
    font-size: 12px;
    color: #59636e;
}

lastmod::before {
    content: ' . $label('lastmod') . ' " ";
}

priority::before {
    content: ' . $label('priority') . ' " ";
}

/* The alternates are HTML link elements, hidden by the browser until told
   otherwise: one line each, the language code and the address. */
xhtml|link {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    color: #59636e;
    overflow-wrap: anywhere;
}

xhtml|link::before {
    content: attr(hreflang);
    display: inline-block;
    min-width: 2.5em;
    margin-right: 8px;
    padding: 0 6px;
    border-radius: 4px;
    background: #ddf4ff;
    color: #0550ae;
    font-weight: 600;
    text-align: center;
}

xhtml|link::after {
    content: attr(href);
}

@media (prefers-color-scheme: dark) {
    urlset {
        background: #0d1117;
        color: #f0f6fc;
    }

    urlset::after,
    lastmod,
    priority,
    xhtml|link {
        color: #9198a1;
    }

    url {
        background: #151b23;
        border-color: #3d444d;
    }

    url::before {
        color: #656c76;
    }

    loc {
        color: #4493f8;
    }

    xhtml|link::before {
        background: #0c2d6b;
        color: #79c0ff;
    }
}
';
}

// Accessible name and hover label of a list screen's SEO link: its visible
// text is only the score number or a dash.
function pg_seo_link_name($row)
{
    require_once(PG_FUNCTIONS_DIR . '/seo.php');

    $score = pg_seo_row_scored($row)
        ? lang('SEO Score') . ': ' . (int) $row['seo_score'] . '/100.'
        : lang('SEO score has not been calculated yet.');

    return $score . ' ' . lang('Click to see the analysis.');
}

/**
 * The first day (Y-m-d, site time zone) of the SEO screens' recent-views
 * window: that many calendar days before today. Stepped in days, not in
 * 86400-second blocks, so a clock change inside the window does not move
 * the first day by one. Pure.
 *
 * @param int $days
 * @param int $now  unix time; 0 for now
 * @return string
 */
function pg_seo_impact_since($days, $now = 0)
{
    $now = ((int) $now > 0) ? (int) $now : time();

    return date('Y-m-d', strtotime('-' . max(1, (int) $days) . ' days', $now));
}

/**
 * The condition that keeps an SEO score write (pg_seo_recalculate()) off a
 * record edited after the pass read it: the record's own time must still be
 * the one read. An edit in between moves it, the write matches nothing and
 * the record stays stale for the next run. Empty when the time was not read.
 * Pure.
 *
 * @param string $type page, product or product_group
 * @param array $row The row as the pass read it.
 * @return string A leading " AND ..." or ''.
 */
function pg_seo_recalc_write_guard($type, array $row)
{
    $column = ($type === 'page') ? 'page_timestamp' : 'timestamp';

    if (!isset($row[$column])) {
        return '';
    }

    return " AND `" . $column . "` = '" . (int) $row[$column] . "'";
}

/**
 * The wide letters, as code points and ranges in hexadecimal: East Asian
 * Width W or F of Unicode 17.0.0
 * (https://www.unicode.org/Public/17.0.0/ucd/EastAsianWidth.txt). The script
 * holds the same list (PG_SEO_WIDE in assets/js/backend.src.js).
 *
 * @return string
 */
function pg_seo_wide_letters()
{
    return '1100-115F 231A-231B 2329-232A 23E9-23EC 23F0 23F3 25FD-25FE 2614-2615 2630-2637 2648-2653 267F '
        . '268A-268F 2693 26A1 26AA-26AB 26BD-26BE 26C4-26C5 26CE 26D4 26EA 26F2-26F3 26F5 26FA 26FD 2705 '
        . '270A-270B 2728 274C 274E 2753-2755 2757 2795-2797 27B0 27BF 2B1B-2B1C 2B50 2B55 2E80-2E99 2E9B-2EF3 '
        . '2F00-2FD5 2FF0-303E 3041-3096 3099-30FF 3105-312F 3131-318E 3190-31E5 31EF-321E 3220-3247 3250-A48C '
        . 'A490-A4C6 A960-A97C AC00-D7A3 F900-FAFF FE10-FE19 FE30-FE52 FE54-FE66 FE68-FE6B FF01-FF60 FFE0-FFE6 '
        . '16FE0-16FE4 16FF0-16FF6 17000-18CD5 18CFF-18D1E 18D80-18DF2 1AFF0-1AFF3 1AFF5-1AFFB 1AFFD-1AFFE '
        . '1B000-1B122 1B132 1B150-1B152 1B155 1B164-1B167 1B170-1B2FB 1D300-1D356 1D360-1D376 1F004 1F0CF '
        . '1F18E 1F191-1F19A 1F200-1F202 1F210-1F23B 1F240-1F248 1F250-1F251 1F260-1F265 1F300-1F320 '
        . '1F32D-1F335 1F337-1F37C 1F37E-1F393 1F3A0-1F3CA 1F3CF-1F3D3 1F3E0-1F3F0 1F3F4 1F3F8-1F43E 1F440 '
        . '1F442-1F4FC 1F4FF-1F53D 1F54B-1F54E 1F550-1F567 1F57A 1F595-1F596 1F5A4 1F5FB-1F64F 1F680-1F6C5 '
        . '1F6CC 1F6D0-1F6D2 1F6D5-1F6D8 1F6DC-1F6DF 1F6EB-1F6EC 1F6F4-1F6FC 1F7E0-1F7EB 1F7F0 1F90C-1F93A '
        . '1F93C-1F945 1F947-1F9FF 1FA70-1FA7C 1FA80-1FA8A 1FA8E-1FAC6 1FAC8 1FACD-1FADC 1FADF-1FAEA '
        . '1FAEF-1FAF8 20000-2FFFD 30000-3FFFD';
}

/**
 * The length of a title or a description as a search result has room for it:
 * a wide letter (Chinese, Japanese, Korean, most emoji) takes the place of
 * two, everything else counts once, a combining mark too. The script's twin
 * is pgSeoMeasuredLength(). Pure.
 *
 * @param mixed $text
 * @return int
 */
function pg_seo_text_length($text)
{
    static $pattern = null;

    if ($pattern === null) {
        $pattern = '/[' . preg_replace('/ ?([0-9A-F]+)/', '\\x{$1}', pg_seo_wide_letters()) . ']/u';
    }

    $text = (string) $text;

    return mb_strlen($text, 'UTF-8') + (int) preg_match_all($pattern, $text);
}

/**
 * What stands under a length that counted a letter twice.
 *
 * @return string
 */
function pg_seo_wide_letters_line()
{
    return lang('A wide letter (Chinese, Japanese, Korean) counts as two, and so do most emoji.');
}
