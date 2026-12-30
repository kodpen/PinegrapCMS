<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pages joined with Google: for each page of the site, what Google says
 * about it (impressions, clicks, click rate, position from
 * seo_search_daily) beside what the site counted (visits that began on it,
 * the forms and orders of those visits, page views from the content rollup)
 * and its SEO score. A Google address and a site page meet on
 * pg_visitor_page_key(). Read by the pages section of the Visitors overview
 * and by GET /reports/pages; loaded by them, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');
require_once(PG_FUNCTIONS_DIR . '/seo.php');

/**
 * How deep each source is read before the join, so a page in the top of one
 * side finds its figures on the other.
 */
const PG_VISITOR_PAGES_DEPTH = 1000;

/**
 * The key of an empty stored landing name: a visit that ended before a page
 * was drawn ("Page cannot be found.", a redirect, a page the visitor may not
 * open). No address can give it, since the query is cut from every key and
 * a reference code is never empty; it is not '' so such a visit is never
 * counted as a home page entrance.
 */
const PG_VISITOR_PAGE_KEY_NONE = '?';

/**
 * The key a page is known by on both sides: the path under the site root
 * without scheme, host, query, fragment, slashes at either end or an .html
 * ending, decoded and lower-cased. The root, its aliases (index.php, a bare
 * host) and every name in $home_names are ''. An empty $address is a stored
 * landing name of a visit that showed no page: PG_VISITOR_PAGE_KEY_NONE,
 * while an address whose path is empty is still the root. A record's reference code
 * (?r=) is the one part of the query kept, as ?r=<code> after the path: a
 * record shown without pretty URLs is a page of its own, and its visits
 * land on that name (pg_visitor_record_landing_name()). A Google address
 * is first cut to its path under the property with pg_gsc_page_label().
 * Pure.
 *
 * @param string $address    a page name, a path or an address
 * @param array  $home_names the names of the pages marked as home
 * @return string
 */
function pg_visitor_page_key($address, array $home_names = array())
{
    $key = trim((string) $address);

    if ($key === '') {
        return PG_VISITOR_PAGE_KEY_NONE;
    }

    // A scheme and host, or a protocol-relative host, is cut down to the
    // path.
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//[^/]*(.*)$#is', $key, $match)) {
        $key = $match[1];
    }

    // The reference code, before the query is cut off.
    $record = '';

    if (preg_match('/\?(?:[^#]*&)?r=([^&#]*)/s', $key, $match)) {
        $code = trim(urldecode($match[1]));

        if ($code !== '') {
            $record = '?r=' . (function_exists('mb_strtolower') ? mb_strtolower($code, 'UTF-8') : strtolower($code));
        }
    }

    $key = preg_replace('/[?#].*$/s', '', $key);
    $key = trim(rawurldecode($key));
    $key = trim($key, '/');
    $key = preg_replace('/\.html?$/i', '', $key);
    $key = function_exists('mb_strtolower') ? mb_strtolower($key, 'UTF-8') : strtolower($key);

    // The root's aliases, as pg_home_page_group_expression() lists them;
    // 'example.com/' is a value some installs recorded for the root.
    if (in_array($key, array('', 'index.php', 'index', 'example.com'), true)) {
        return $record;
    }

    foreach ($home_names as $name) {
        $name = trim((string) $name, " /\t\n\r");
        $name = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);

        if (($name !== '') && ($key === $name)) {
            return $record;
        }
    }

    return $key . $record;
}

/**
 * A Google address cut to its path under the site (pg_gsc_page_label()),
 * whichever of http and https it has: a domain property downloads both
 * schemes of the site's host, and both are the site's page. An address of
 * another host keeps its host. Pure.
 *
 * @param string $url      a Google page address
 * @param string $site_url pg_gsc_site_url()
 * @return string
 */
function pg_visitor_pages_google_path($url, $site_url)
{
    $url = (string) $url;
    $site_url = (string) $site_url;

    if (preg_match('#^(https?)://#i', $url, $own) && preg_match('#^https?(://.*)$#is', $site_url, $site)) {
        $site_url = strtolower($own[1]) . $site[1];
    }

    return pg_gsc_page_label($url, $site_url);
}

/**
 * The rows of the table, one per page key, in the order the keys first
 * appear: Google pages, then landing pages, then viewed pages. Pure.
 *
 *   key, clicks, impressions, ctr, position (null without a Google row),
 *   visits, forms, orders (of the visits that began on the page),
 *   page_views, page_id (0 when no site page has the key), score (null
 *   when the page was never scored)
 *
 * @param array  $google     pg_gsc_top('page') rows: name, clicks, impressions, position
 * @param array  $landing    pg_visitor_breakdown('landing_page_name') rows
 * @param array  $views      array('page_name', 'views') rows of the content rollup
 * @param array  $pages      array('page_id', 'page_name', 'page_home', 'seo_score', 'scored') rows
 * @param string $site_url   pg_gsc_site_url()
 * @param array  $home_names the names of the pages marked as home
 * @return array key => row
 */
function pg_visitor_pages_join(array $google, array $landing, array $views, array $pages, $site_url, array $home_names)
{
    $rows = array();

    $row = function ($key) use (&$rows) {
        if (!isset($rows[$key])) {
            $rows[$key] = array(
                'key' => (string) $key, 'clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null,
                'weighted' => 0.0, 'visits' => 0, 'forms' => 0, 'orders' => 0, 'page_views' => 0,
                'page_id' => 0, 'score' => null,
            );
        }
    };

    foreach ($google as $item) {
        $key = pg_visitor_page_key(pg_visitor_pages_google_path((string) $item['name'], $site_url), $home_names);
        $row($key);
        $impressions = (int) $item['impressions'];
        $rows[$key]['clicks'] = (int) $rows[$key]['clicks'] + (int) $item['clicks'];
        $rows[$key]['impressions'] = (int) $rows[$key]['impressions'] + $impressions;
        $rows[$key]['weighted'] += (float) $item['position'] * $impressions;
    }

    // A visit that showed no page has no row: it landed on no page.
    foreach ($landing as $item) {
        $key = pg_visitor_page_key((string) $item['value'], $home_names);

        if ($key === PG_VISITOR_PAGE_KEY_NONE) {
            continue;
        }

        $row($key);
        $rows[$key]['visits'] += isset($item['visits']) ? (int) $item['visits'] : 0;
        $rows[$key]['forms'] += isset($item['forms_submitted']) ? (int) $item['forms_submitted'] : 0;
        $rows[$key]['orders'] += isset($item['orders_completed']) ? (int) $item['orders_completed'] : 0;
    }

    foreach ($views as $item) {
        $key = pg_visitor_page_key((string) $item['page_name'], $home_names);

        if ($key === PG_VISITOR_PAGE_KEY_NONE) {
            continue;
        }

        $row($key);
        $rows[$key]['page_views'] += (int) $item['views'];
    }

    // A page joins the rows the figures made; a page without figures adds none.
    foreach ($pages as $page) {
        $key = ((string) $page['page_home'] === 'yes') ? '' : pg_visitor_page_key((string) $page['page_name'], $home_names);

        if (!isset($rows[$key]) || ($rows[$key]['page_id'] && ($key === ''))) {
            continue;
        }

        $rows[$key]['page_id'] = (int) $page['page_id'];
        $rows[$key]['score'] = !empty($page['scored']) ? (int) $page['seo_score'] : null;
        $rows[$key]['score_stale'] = !empty($page['stale']);
    }

    foreach ($rows as $key => $item) {
        if ($item['impressions'] !== null) {
            $rows[$key]['ctr'] = pg_gsc_ctr($item['clicks'], $item['impressions']);
            $rows[$key]['position'] = ($item['impressions'] > 0) ? ($item['weighted'] / $item['impressions']) : 0.0;
        }

        unset($rows[$key]['weighted']);
    }

    return $rows;
}


/**
 * The rows largest first by one column, a row without the figure last,
 * then by visits and by key. Pure.
 *
 * @param array  $rows pg_visitor_pages_join()
 * @param string $by   clicks, visits or score; anything else is visits
 * @return array
 */
function pg_visitor_pages_sort(array $rows, $by)
{
    if (!in_array($by, array('clicks', 'visits', 'score'), true)) {
        $by = 'visits';
    }

    uasort($rows, function ($a, $b) use ($by) {
        $x = $a[$by];
        $y = $b[$by];

        if (($x === null) !== ($y === null)) {
            return ($x === null) ? 1 : -1;
        }

        if ($x !== $y) {
            return ($x > $y) ? -1 : 1;
        }

        if ($a['visits'] !== $b['visits']) {
            return ($a['visits'] > $b['visits']) ? -1 : 1;
        }

        return strcmp((string) $a['key'], (string) $b['key']);
    });

    return $rows;
}

/**
 * The names of the pages marked as home.
 *
 * @return array
 */
function pg_visitor_pages_home_names()
{
    $names = array();

    foreach ((array) db_items("SELECT page_name FROM page WHERE page_home = 'yes'") as $row) {
        $names[] = (string) $row['page_name'];
    }

    return $names;
}

/**
 * Page views of a window by recorded page name, from the content rollup,
 * with the item each name was counted for, so a record's address finds its
 * record (pg_visitor_record_key_map()).
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @return array list of array('page_name', 'item_type', 'item_id', 'views')
 */
function pg_visitor_pages_views($first, $last)
{
    if (!function_exists('pg_visitor_rollup_ready') || !pg_visitor_rollup_ready()) {
        return array();
    }

    // Grouped by the name's checksums and the name read by the first row of
    // each group: with the name itself the temporary table is too wide for
    // memory on a site with many pages.
    $rows = db_items("SELECT first_row.page_name, first_row.item_type, first_row.item_id, ranked.total_views AS views
        FROM (
            SELECT MIN(part.first_id) AS first_id, SUM(part.part_views) AS total_views
            FROM " . pg_visitor_content_parts_sql("stat_date >= '" . e($first) . "' AND stat_date <= '" . e($last) . "'") . " AS part
            INNER JOIN visitor_content_hourly AS named ON named.id = part.first_id
            GROUP BY " . pg_visitor_name_group_sql(false, 'named.page_name') . ", named.item_type, named.item_id
            ORDER BY total_views DESC, first_id ASC
            LIMIT " . PG_VISITOR_PAGES_DEPTH . "
        ) AS ranked
        INNER JOIN visitor_content_hourly AS first_row ON first_row.id = ranked.first_id
        ORDER BY ranked.total_views DESC, ranked.first_id ASC");

    return is_array($rows) ? $rows : array();
}

/**
 * The site pages whose names are among the keys, and the home pages, with
 * their SEO scores.
 *
 * @param array $keys page keys
 * @return array list of array('page_id', 'page_name', 'page_home', 'seo_score', 'scored', 'stale')
 */
function pg_visitor_pages_records(array $keys)
{
    $names = array();

    foreach ($keys as $key) {
        if (($key !== '') && (strpos((string) $key, '/') === false)) {
            $names[] = "'" . e((string) $key) . "'";
        }
    }

    $checked = pg_seo_schema_ready() ? 'seo_checked_at' : "'0' AS seo_checked_at";

    $rows = db_items("SELECT page_id, page_name, page_home, seo_score, " . $checked . ", seo_analysis_current
        FROM page
        WHERE (page_home = 'yes')" . ($names ? " OR (page_name IN (" . implode(', ', array_slice($names, 0, PG_VISITOR_PAGES_DEPTH)) . "))" : '') . "
        ORDER BY page_id");

    $out = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        // A row that predates seo_checked_at falls back to the current flag.
        if (!pg_seo_schema_ready()) {
            unset($row['seo_checked_at']);
        }

        $row['scored'] = pg_seo_row_scored($row);
        // Changed since it was scored: the screen shows the last score, an
        // application is given none (api_page_figures()).
        $row['stale'] = ((int) $row['seo_analysis_current'] !== 1);
        $out[] = $row;
    }

    return $out;
}

/**
 * The Google window for a period: its number of days, ending on its last
 * day or on the latest day Google has published, whichever comes first,
 * and starting no earlier than the first day downloaded.
 *
 * @param string $to   Y-m-d, the period's last day
 * @param int    $days the period's length
 * @return array from, to (Y-m-d), the rest of pg_gsc_period() and google
 *               (pg_visitor_pages_window_of())
 */
function pg_visitor_pages_window($to, $days)
{
    return pg_visitor_pages_window_of($to, $days, pg_gsc_latest_day(), pg_gsc_oldest_day());
}

/**
 * pg_visitor_pages_window() on given days. A day before the first one
 * downloaded has no Google figures, so counting the visits of that day
 * would set clicks against visits of other days. Pure.
 *
 * @param string $to     Y-m-d, the period's last day
 * @param int    $days   the period's length
 * @param string $latest Y-m-d, the latest day with Google figures, '' for none
 * @param string $oldest Y-m-d, the first day with Google figures, '' for none
 * @return array from, to (Y-m-d), the rest of pg_gsc_period(), google:
 *               false when the period ends before the first downloaded day,
 *               and clipped: true when from was moved up to that day
 */
function pg_visitor_pages_window_of($to, $days, $latest, $oldest)
{
    $latest = (string) $latest;
    $oldest = (string) $oldest;
    $end = (($latest !== '') && ($latest < (string) $to)) ? $latest : (string) $to;
    $window = pg_gsc_period($end, max(1, (int) $days));

    // A period that ends before the first downloaded day has no Google
    // day: it stays itself and says so, and the caller draws it without
    // the Google columns.
    $window['google'] = !(($oldest !== '') && ($oldest > $window['to']));

    $window['clipped'] = $window['google'] && ($oldest !== '') && ($oldest > $window['from']);

    if ($window['clipped']) {
        $window['from'] = $oldest;
    }

    return $window;
}

/**
 * The heading over the Google columns of a clipped window: "Google · 3 Mar
 * – 18 Dec 2026", the days its figures count, in the panel's date order and
 * language. The period picker still names the period asked, so without it
 * the columns would seem to count days Google never sent. '' when the
 * window is not clipped or has no Google day: the columns need no heading.
 * Not escaped.
 *
 * @param array       $window      pg_visitor_pages_window_of()
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @return string
 */
function pg_visitor_pages_google_heading(array $window, $date_format = null)
{
    if (empty($window['google']) || empty($window['clipped'])) {
        return '';
    }

    $from = strtotime($window['from'] . ' 12:00:00');
    $to = strtotime($window['to'] . ' 12:00:00');

    $range = pg_list_period_heading(array(
        'start_month' => (int) date('n', $from),
        'start_day'   => (int) date('j', $from),
        'start_year'  => (int) date('Y', $from),
        'stop_month'  => (int) date('n', $to),
        'stop_day'    => (int) date('j', $to),
        'stop_year'   => (int) date('Y', $to),
    ), $date_format, true);

    return lang(array('string' => 'Google · {var:1}', 'vars' => array($range)));
}

/**
 * Rows of the join with the record a record's address names: record_id,
 * title (null when none or untitled), form_name and reference_code ('' when
 * none). Pure.
 *
 * @param array $rows    pg_visitor_pages_join() rows
 * @param array $records pg_visitor_record_keys()
 * @return array
 */
function pg_visitor_pages_with_records(array $rows, array $records)
{
    foreach ($rows as $key => $row) {
        $record = isset($records[(string) $key]) ? $records[(string) $key] : null;

        $rows[$key]['record_id'] = $record ? (int) $record['record_id'] : null;
        $rows[$key]['title'] = ($record && ($record['title'] !== '')) ? $record['title'] : null;
        $rows[$key]['form_name'] = $record ? (string) $record['form_name'] : '';
        $rows[$key]['reference_code'] = $record ? (string) $record['reference_code'] : '';
    }

    return $rows;
}

/**
 * Rows of the join with their record's SEO score: a row naming a record
 * shows the record's own score (pg_seo_record_scores()), null while it has
 * none; the drawing page's score is never its record's. Pure.
 *
 * @param array $rows   pg_visitor_pages_with_records() rows
 * @param array $scores record id => score
 * @return array
 */
function pg_visitor_pages_with_record_scores(array $rows, array $scores)
{
    foreach ($rows as $key => $row) {
        if (!empty($row['record_id'])) {
            $rows[$key]['score'] = isset($scores[(int) $row['record_id']]) ? (int) $scores[(int) $row['record_id']] : null;
        }
    }

    return $rows;
}

/**
 * The pages of a window, joined, with their scores and the records their
 * addresses name.
 *
 * @param string|int $from   Y-m-d or first moment
 * @param string|int $to     Y-m-d or last moment counted
 * @param bool       $google with Google's figures (the site is linked)
 * @param array      $user   who reads: a user (role 3) gets no row of a record
 *                           they are not told by name
 *                           (pg_visitor_record_keys_told())
 * @return array 'rows' => pg_visitor_pages_join() rows, 'summary_days',
 *               'raw_days', 'summary_to' of the visit figures
 */
function pg_visitor_pages($from, $to, $google, $user)
{
    $first = is_int($from) ? date('Y-m-d', $from) : (string) $from;
    $last = is_int($to) ? date('Y-m-d', $to) : (string) $to;

    $landing = pg_visitor_breakdown('landing_page_name', $from, $to, PG_VISITOR_PAGES_DEPTH);
    $landing_rows = is_array($landing) ? $landing['rows'] : array();
    $google_rows = $google ? pg_gsc_top('page', $first, $last, PG_VISITOR_PAGES_DEPTH) : array();
    $views = pg_visitor_pages_views($first, $last);
    $site_url = pg_gsc_site_url();
    $home_names = pg_visitor_pages_home_names();

    $rows = pg_visitor_pages_join($google_rows, $landing_rows, $views, array(), $site_url, $home_names);

    // The scores are read for the pages the figures name.
    if ($rows) {
        $rows = pg_visitor_pages_join($google_rows, $landing_rows, $views, pg_visitor_pages_records(array_keys($rows)), $site_url, $home_names);
    }

    // The record of an address is the one the rollup counted its views for.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

    $addresses = array_values(array_filter(array_map('strval', array_keys($rows)), 'pg_visitor_record_is_address'));

    // Who is told only some of the records has them found among all the
    // records viewed: an address without its record is not told.
    $judged = $addresses && ((int) $user['role'] >= 3);
    $map = $addresses ? pg_visitor_record_key_map($judged ? pg_visitor_record_views_read($first, $last) : $views, $home_names) : array();

    if ($judged) {
        $told = pg_visitor_record_keys_told($addresses, $addresses, $map, $user);
        $rows = array_diff_key($rows, array_flip(array_diff($addresses, $told)));
        $addresses = array_values($told);
    }

    $records = $addresses ? pg_visitor_record_keys($addresses, $map) : array();
    $rows = pg_visitor_pages_with_records($rows, $records);

    if ($records) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

        $rows = pg_visitor_pages_with_record_scores($rows, pg_seo_record_scores(array_column($records, 'record_id')));
    }

    return array(
        'rows'         => $rows,
        'summary_days' => is_array($landing) ? (int) $landing['summary_days'] : 0,
        'raw_days'     => is_array($landing) ? (int) $landing['raw_days'] : 0,
        'summary_to'   => is_array($landing) ? $landing['summary_to'] : null,
    );
}

/**
 * One page's views on each day of a window, from the content rollup (the
 * page drawn, records shown on it included), days without views left out.
 *
 * @param int    $page_id
 * @param string $first   Y-m-d
 * @param string $last    Y-m-d
 * @return array list of array('date' => Y-m-d, 'page_views' => int), oldest first
 */
function pg_visitor_page_days($page_id, $first, $last)
{
    if (((int) $page_id <= 0) || !function_exists('pg_visitor_rollup_ready') || !pg_visitor_rollup_ready()) {
        return array();
    }

    $rows = db_items("SELECT stat_date, SUM(views) AS views
        FROM visitor_content_hourly
        WHERE page_id = '" . (int) $page_id . "' AND stat_date >= '" . e($first) . "' AND stat_date <= '" . e($last) . "'
        GROUP BY stat_date
        ORDER BY stat_date");
    $out = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        if ((int) $row['views'] > 0) {
            $out[] = array('date' => (string) $row['stat_date'], 'page_views' => (int) $row['views']);
        }
    }

    return $out;
}

/**
 * The day of a window a page was viewed most, the earliest of equal days;
 * null for a window without views. Pure.
 *
 * @param array $days pg_visitor_page_days()
 * @return array|null date, page_views
 */
function pg_visitor_page_busiest(array $days)
{
    $best = null;

    foreach ($days as $day) {
        if (((int) $day['page_views'] > 0) && (!$best || ((int) $day['page_views'] > $best['page_views']))) {
            $best = array('date' => (string) $day['date'], 'page_views' => (int) $day['page_views']);
        }
    }

    return $best;
}
