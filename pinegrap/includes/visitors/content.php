<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Content tab: the articles and the products that rose and fell against
 * the earlier period, by the rule of the dashboard's Content moves card
 * (pg_content_move()), then the records table: pages, articles, products or
 * landing pages with their trend, views, change, clicks and the share that
 * scrolled to the end. Every page and item is read once for both periods
 * from the content rollup (visitor_content_hourly); names, trends and clicks
 * are read for the rows shown alone. A record the reader may not be told by
 * name has no row (pg_content_named()). The landing pages are
 * pg_visitor_breakdown()'s, every name of the home page folded into one row
 * and a record's address named by its title.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

/**
 * How many records a page of the table shows.
 */
const PG_VISITORS_CONTENT_ROWS = 25;

/**
 * How many rows each of the four cards names.
 */
const PG_VISITORS_CONTENT_CARD_ROWS = 3;

/**
 * How many landing pages are read, before they are folded and searched.
 */
const PG_VISITORS_CONTENT_DEPTH = 200;

/**
 * How many records are read for the lists, the most viewed of either period
 * first.
 */
const PG_VISITORS_CONTENT_READ = 5000;

/**
 * How many points a trend line has at most.
 */
const PG_VISITORS_CONTENT_POINTS = 31;

/**
 * The window of a rollup read: first day, last day and the last hour of the
 * last day counted, from a first moment and the moment after the last one,
 * by the site's clock. Pure.
 *
 * @param int $from_ts
 * @param int $to_ts excluded
 * @return array array('first' => Y-m-d, 'last' => Y-m-d, 'last_hour' => 0-23)
 */
function pg_visitors_content_window($from_ts, $to_ts)
{
    $end = max((int) $from_ts, (int) $to_ts - 1);

    return array(
        'first'     => date('Y-m-d', (int) $from_ts),
        'last'      => date('Y-m-d', $end),
        'last_hour' => (int) date('G', $end),
    );
}

/**
 * What the reader chose in the table's head. A kind the site does not have,
 * and no choice, is the first kind; an unknown collection is all of them.
 * Pure.
 *
 * @param array    $request     $_GET
 * @param string[] $kinds       the kinds the site has, the default one first
 * @param int[]    $collections form page ids, or group ids for the products
 * @return array kind, collection (0 for all), search, sort (views, change),
 *               up (smallest first), page
 */
function pg_visitors_content_choice(array $request, array $kinds, array $collections)
{
    $asked = array();

    foreach (array('kind', 'collection', 'search', 'sort', 'page') as $name) {
        $value = $request['content_' . $name] ?? '';
        $asked[$name] = is_scalar($value) ? trim((string) $value) : '';
    }

    $kind = in_array($asked['kind'], $kinds, true) ? $asked['kind'] : (string) reset($kinds);
    $sort = in_array($asked['sort'], array('views_up', 'change', 'change_up'), true) ? $asked['sort'] : 'views';

    return array(
        'kind'       => $kind,
        'collection' => (in_array($kind, array('article', 'product'), true) && in_array((int) $asked['collection'], $collections, true)) ? (int) $asked['collection'] : 0,
        'search'     => mb_substr($asked['search'], 0, 100, 'UTF-8'),
        'sort'       => (strpos($sort, 'change') === 0) ? 'change' : 'views',
        'up'         => (substr($sort, -3) === '_up'),
        'page'       => max(1, (int) $asked['page']),
    );
}

/**
 * The address of the table with a choice changed: the first page again,
 * unless the page is what changes. Pure.
 *
 * @param array $period pg_visitor_period()
 * @param array $choice pg_visitors_content_choice()
 * @param array $change
 * @return string
 */
function pg_visitors_content_url(array $period, array $choice, array $change = array())
{
    $choice = $change + array('page' => 1) + $choice;
    $query = array('content_kind' => $choice['kind']);

    if ($choice['collection'] && in_array($choice['kind'], array('article', 'product'), true)) {
        $query['content_collection'] = $choice['collection'];
    }

    if ($choice['search'] !== '') {
        $query['content_search'] = $choice['search'];
    }

    if (($choice['sort'] !== 'views') || $choice['up']) {
        $query['content_sort'] = $choice['sort'] . ($choice['up'] ? '_up' : '');
    }

    if ($choice['page'] > 1) {
        $query['content_page'] = $choice['page'];
    }

    if (!empty($choice['export'])) {
        $query['content_export'] = 1;
    }

    return pg_visitors_tab_url('content', pg_visitor_period_query($period) . '&' . http_build_query($query, '', '&')) . (empty($choice['export']) ? '#content_records' : '');
}

/**
 * The views of every page and item in the period and in the earlier one, in
 * one read: a page is one row by its id (by its recorded name when it has
 * none), an item one row whichever page showed it. The earlier period stops
 * at the hour the period has reached.
 *
 * CONCAT() keeps the read on idx_date_content, which holds every column it
 * needs. The rows are grouped by numbers: a recorded name in the grouping
 * made a temporary table too wide for memory.
 *
 * @param array $period pg_visitor_period()
 * @param bool  $shop   products and their groups are read
 * @return array[] each with item_type, item_id, page_id, page_name, now,
 *                 before
 */
function pg_visitors_content_read(array $period, $shop)
{
    if (!pg_visitor_rollup_ready()) {
        return array();
    }

    $window = pg_visitors_content_window($period['from_ts'], $period['to_ts']);
    $earlier = pg_visitors_content_window($period['previous_from_ts'], $period['previous_to_ts']);
    $types = array('', 'form', 'product', 'product_group');
    $asked = $shop ? $types : array('', 'form');
    $sums = "SUM(CASE WHEN stat_date >= '" . $window['first'] . "' AND (stat_date < '" . $window['last'] . "' OR stat_hour <= " . $window['last_hour'] . ") THEN views ELSE 0 END) AS views_now,
             SUM(CASE WHEN stat_date < '" . $earlier['last'] . "' OR (stat_date = '" . $earlier['last'] . "' AND stat_hour <= " . $earlier['last_hour'] . ") THEN views ELSE 0 END) AS views_before";
    $dates = "stat_date >= '" . $earlier['first'] . "' AND stat_date <= '" . $window['last'] . "'";
    $rows = array();

    foreach ((array) db_items(
        "SELECT * FROM (SELECT FIELD(item_type, '', 'form', 'product', 'product_group') - 1 AS type_number, CASE WHEN item_type = '' THEN page_id ELSE item_id END AS number, MAX(page_id) AS top_page,
             " . $sums . "
         FROM visitor_content_hourly
         WHERE " . $dates . " AND CONCAT(item_type, '') IN ('" . implode("', '", $asked) . "')
         GROUP BY type_number, number) AS sums
         WHERE number > 0 AND views_now + views_before > 0
         ORDER BY GREATEST(views_now, views_before) DESC, type_number, number
         LIMIT " . PG_VISITORS_CONTENT_READ) as $row) {
        $type = $types[(int) $row['type_number']];
        $rows[] = array('item_type' => $type, 'item_id' => ($type === '') ? 0 : (int) $row['number'], 'page_id' => (int) $row['top_page'], 'page_name' => '', 'now' => (int) $row['views_now'], 'before' => (int) $row['views_before']);
    }

    // Pages without an id, one row a name: few, and the index on the page id
    // finds them.
    foreach ((array) db_items(
        "SELECT MAX(page_name) AS top_name, " . $sums . "
         FROM visitor_content_hourly
         WHERE item_type = '' AND page_id = 0 AND " . $dates . "
         GROUP BY page_name
         ORDER BY views_now DESC, top_name
         LIMIT " . PG_VISITORS_CONTENT_DEPTH) as $row) {
        $rows[] = array('item_type' => '', 'item_id' => 0, 'page_id' => 0, 'page_name' => (string) $row['top_name'], 'now' => (int) $row['views_now'], 'before' => (int) $row['views_before']);
    }

    return $rows;
}

/**
 * The rows by kind. Articles and products are those the reader is told by
 * name (pg_content_named()), and the product groups stand among the
 * products. Another form's records stand among the pages, for a reader told
 * every record; a record no longer there has no row, and the page that draws the records
 * leaves the pages.
 *
 * @param array[] $rows  pg_visitors_content_read()
 * @param array   $named pg_content_named()
 * @param array   $other record id => true, the other forms' records told
 * @param int[]   $home  page ids of the home pages
 * @return array page, article, product: lists of rows
 */
function pg_visitors_content_split(array $rows, array $named, array $other, array $home)
{
    $rows = array_filter($rows, function ($row) use ($named, $other) {
        return !in_array($row['item_type'], array('form', 'product'), true) || isset($named[$row['item_type']][$row['item_id']])
            || (($row['item_type'] === 'form') && isset($other[$row['item_id']]));
    });
    $kinds = array('page' => array(), 'article' => array(), 'product' => array());

    foreach (pg_visitor_record_drop_drawing($rows, $home) as $row) {
        if (($row['item_type'] === 'form') && isset($named['form'][$row['item_id']])) {
            $row['collection'] = (int) $named['form'][$row['item_id']]['form_page_id'];
            $kinds['article'][] = $row;
        } else {
            $kinds[in_array($row['item_type'], array('product', 'product_group'), true) ? 'product' : 'page'][] = $row;
        }
    }

    return $kinds;
}

/**
 * Rows in the chosen order; by change, a row without an earlier figure is
 * last either way. Pure.
 *
 * @param array[] $rows each with now, before
 * @param string  $sort views, change
 * @param bool    $up   smallest first
 * @return array[]
 */
function pg_visitors_content_sort(array $rows, $sort, $up)
{
    $by_change = ($sort === 'change');

    foreach ($rows as $index => $row) {
        $rows[$index]['order'] = $by_change ? pg_visitors_change_data($row['now'], $row['before'])['percent'] : $row['now'];
    }

    usort($rows, function ($a, $b) use ($up) {
        return ((int) ($a['order'] === null) <=> (int) ($b['order'] === null))
            ?: ($up ? ($a['order'] <=> $b['order']) : ($b['order'] <=> $a['order']))
            ?: ($b['now'] <=> $a['now'])
            ?: strcmp($a['item_type'] ?? '', $b['item_type'] ?? '')
            ?: (($a['item_id'] ?? 0) <=> ($b['item_id'] ?? 0))
            ?: (($a['page_id'] ?? 0) <=> ($b['page_id'] ?? 0));
    });

    return $rows;
}

/**
 * The ids of some rows by their type, a page's under ''.
 *
 * @param array[] $rows
 * @return array type => list of ids
 */
function pg_visitors_content_ids(array $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $id = ($row['item_type'] === '') ? $row['page_id'] : $row['item_id'];

        if ($id > 0) {
            $ids[$row['item_type']][(int) $id] = (int) $id;
        }
    }

    return $ids;
}

/**
 * The rows whose name or address holds the words.
 *
 * @param array[] $rows
 * @param string  $search
 * @return array[]
 */
function pg_visitors_content_search(array $rows, $search)
{
    if ($search === '') {
        return $rows;
    }

    $like = "LIKE '%" . e(escape_like($search)) . "%'";
    $found = array();

    foreach (pg_visitors_content_ids($rows) as $type => $ids) {
        $in = " IN (" . implode(',', $ids) . ")";

        if ($type === '') {
            $query = "SELECT page_id FROM page WHERE page_name " . $like . " AND page_id" . $in;
        } elseif ($type === 'form') {
            $query = "SELECT id FROM forms WHERE address_name " . $like . " AND id" . $in . "
                UNION SELECT form_data.form_id FROM form_data INNER JOIN form_fields ON form_fields.id = form_data.form_field_id AND form_fields.rss_field = 'title'
                WHERE form_data.data " . $like . " AND form_data.form_id" . $in;
        } else {
            $query = "SELECT id FROM " . (($type === 'product') ? 'products' : 'product_groups') . " WHERE (name " . $like . " OR short_description " . $like . " OR address_name " . $like . ") AND id" . $in;
        }

        $found[$type] = array_fill_keys(array_map('intval', (array) db_values($query)), true);
    }

    return array_values(array_filter($rows, function ($row) use ($found, $search) {
        if (($row['item_type'] === '') && !$row['page_id']) {
            return mb_stripos($row['page_name'], $search, 0, 'UTF-8') !== false;
        }

        return isset($found[$row['item_type']][($row['item_type'] === '') ? $row['page_id'] : $row['item_id']]);
    }));
}

/**
 * The group each product stands in, the first of its groups on sale.
 *
 * @param int[] $ids product ids
 * @return array product id => group name
 */
function pg_visitors_content_groups(array $ids)
{
    $groups = array();

    if ($ids) {
        foreach ((array) db_items(
            "SELECT products_groups_xref.product, product_groups.name FROM products_groups_xref
             INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
             WHERE products_groups_xref.product IN (" . implode(',', array_map('intval', $ids)) . ") AND product_groups.enabled = '1'" . pg_catalog_bin_live_sql('product_groups') . "
             ORDER BY products_groups_xref.sort_order, product_groups.id") as $row) {
            $groups += array((int) $row['product'] => trim((string) $row['name']));
        }
    }

    return $groups;
}

/**
 * The groups on sale the products table can be narrowed to: those the viewed
 * products stand in and those viewed themselves.
 *
 * @param array $ids pg_visitors_content_ids(): product, product_group
 * @return array group id => name in order; group id => product id => true
 */
function pg_visitors_content_members(array $ids)
{
    $members = array();
    $groups = $ids['product_group'] ?? array();

    if (!empty($ids['product'])) {
        foreach ((array) db_items("SELECT product, product_group FROM products_groups_xref WHERE product IN (" . implode(',', $ids['product']) . ")") as $row) {
            $members[(int) $row['product_group']][(int) $row['product']] = true;
        }
    }

    $groups += array_combine(array_keys($members), array_keys($members));

    $names = $groups ? array_column((array) db_items(
        "SELECT id, CASE WHEN name <> '' THEN name ELSE short_description END AS label FROM product_groups
         WHERE id IN (" . implode(',', $groups) . ") AND enabled = '1'" . pg_catalog_bin_live_sql('product_groups') . "
         ORDER BY label, id"), 'label', 'id') : array();

    return array($names, $members);
}

/**
 * Rows with their name, link, address and second line. A page's name is the
 * one it has now; a page no longer there keeps its recorded name and has no
 * link.
 *
 * @param array[] $rows
 * @return array[] with label, url, address, group
 */
function pg_visitors_content_names(array $rows)
{
    $pages = array();
    $records = array();
    $products = array();

    foreach ($rows as $row) {
        $pages[$row['page_id']] = (int) $row['page_id'];

        if ($row['item_type'] === 'form') {
            $records[] = $row['item_id'];
        } elseif ($row['item_type'] === 'product') {
            $products[] = $row['item_id'];
        }
    }

    unset($pages[0]);
    $names = $pages ? db_items("SELECT page_id, page_name FROM page WHERE page_id IN (" . implode(',', $pages) . ")") : array();
    $names = array_column(is_array($names) ? $names : array(), 'page_name', 'page_id');
    $gone = array_diff_key($pages, $names);
    $old = $gone ? array_column((array) db_items("SELECT page_id, MAX(page_name) AS top_name FROM visitor_content_hourly WHERE page_id IN (" . implode(',', $gone) . ") GROUP BY page_id"), 'top_name', 'page_id') : array();

    foreach ($rows as $index => $row) {
        $rows[$index]['page_name'] = $names[$row['page_id']] ?? $old[$row['page_id']] ?? $row['page_name'];
    }

    $base = pg_visitor_records_base();
    $rows = pg_visitor_record_apply(pg_visitor_label_content_rows($rows), pg_visitor_records_read($records), $base);
    $groups = pg_visitors_content_groups($products);

    foreach ($rows as $index => $row) {
        $row['url'] = isset($gone[$row['page_id']]) ? '' : $row['url'];
        $row['address'] = (strpos($row['url'], $base) === 0) ? '/' . ltrim(rawurldecode(substr($row['url'], strlen($base))), '/') : '';
        $row['group'] = ($row['item_type'] === 'product_group') ? lang('Product group') : (($row['item_type'] === 'product') ? ($groups[$row['item_id']] ?? '') : $row['form_name']);
        $rows[$index] = $row;
    }

    return $rows;
}

/**
 * The points of a trend line: a day's views each, or as many days together
 * as keep the line short; days too few for a whole point at the start are
 * left out. Pure.
 *
 * @param array  $views Y-m-d => views
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @return int[]
 */
function pg_visitors_content_points(array $views, $first, $last)
{
    $utc = new DateTimeZone('UTC');
    $day = new DateTime($first, $utc);
    $days = (int) $day->diff(new DateTime($last, $utc))->days + 1;
    $size = (int) ceil($days / PG_VISITORS_CONTENT_POINTS);
    $skip = $days % $size;
    $points = array_fill(0, (int) floor($days / $size), 0);

    for ($index = 0; $index < $days; $index++) {
        if ($index >= $skip) {
            $points[(int) floor(($index - $skip) / $size)] += (int) ($views[$day->format('Y-m-d')] ?? 0);
        }

        $day->modify('+1 day');
    }

    return $points;
}

/**
 * A trend line, drawn from nothing up to its highest point. Pure but for
 * lang().
 *
 * @param int[] $points
 * @return string HTML
 */
function pg_visitors_content_line(array $points)
{
    $count = count($points);
    $top = $count ? max($points) : 0;

    if ($count < 2) {
        return '<span class="pg-visitors-change is-none" aria-hidden="true">–</span>';
    }

    $line = array();

    foreach (array_values($points) as $index => $value) {
        $line[] = round(1 + $index * 94 / ($count - 1), 1);
        $line[] = round(22 - ($top ? $value * 20 / $top : 0), 1);
    }

    $label = lang(array('string' => 'Trend: lowest {var:1}, highest {var:2}', 'vars' => array(pg_format_number(min($points), 0), pg_format_number($top, 0))));

    // A number turned to text takes the locale's comma before PHP 8.
    return '<svg class="pg-visitors-trend" viewBox="0 0 96 24" width="96" height="24" role="img" aria-label="' . h($label) . '"><title>' . h($label) . '</title><polyline points="' . str_replace(',', '.', implode(' ', $line)) . '"/></svg>';
}

/**
 * The trend, the clicks and the share that scrolled to the end of some rows,
 * by type and id. The clicks and the share are null when no view was
 * measured. A record's figures are its own, a page's those of the page
 * without a record.
 *
 * @param array[] $rows
 * @param array   $window pg_visitors_content_window()
 * @param bool    $trend  the points are read too
 * @return array type => id => array(points, clicks, end)
 */
function pg_visitors_content_figures(array $rows, array $window, $trend = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');

    $hourly = ($window['first'] === $window['last']);
    $clicks = pg_page_clicks_ready();
    $records = $clicks && pg_page_clicks_records_ready();
    $figures = array();

    foreach (pg_visitors_content_ids($rows) as $type => $ids) {
        $column = ($type === '') ? 'page_id' : 'item_id';
        $of = "item_type = '" . e($type) . "' AND " . $column . " IN (" . implode(',', $ids) . ")";
        $figures[$type] = array_fill_keys($ids, array('points' => array(), 'clicks' => null, 'end' => null));
        $views = array();
        $counted = array();

        if ($trend) {
            foreach ((array) db_items("SELECT " . $column . " AS number, " . ($hourly ? 'stat_hour' : 'stat_date') . " AS moment, SUM(views) AS total
                FROM visitor_content_hourly WHERE " . $of . " AND stat_date BETWEEN '" . $window['first'] . "' AND '" . $window['last'] . "' GROUP BY number, moment") as $row) {
                $views[(int) $row['number']][$row['moment']] = (int) $row['total'];
            }
        }

        if ($records || ($clicks && ($type === ''))) {
            $of = ($type === '') ? "page_id IN (" . implode(',', $ids) . ")" . pg_page_clicks_own_sql() : $of;

            foreach ((array) db_items("SELECT " . $column . " AS number, kind AS what, depth AS tenth, SUM(hits) AS total
                FROM page_click_daily WHERE " . $of . " AND " . pg_page_clicks_where_sql($window['first'], $window['last']) . " AND kind IN ('view', 'depth', 'element', 'other')
                GROUP BY number, what, tenth") as $row) {
                $counted[(int) $row['number']][$row['what']][(int) $row['tenth']] = (int) $row['total'];
            }
        }

        foreach ($ids as $id) {
            if ($trend) {
                $figures[$type][$id]['points'] = $hourly
                    ? array_values(array_replace(array_fill(0, $window['last_hour'] + 1, 0), $views[$id] ?? array()))
                    : pg_visitors_content_points($views[$id] ?? array(), $window['first'], $window['last']);
            }

            if (isset($counted[$id])) {
                $figures[$type][$id]['clicks'] = array_sum($counted[$id]['element'] ?? array()) + array_sum($counted[$id]['other'] ?? array());
                $figures[$type][$id]['end'] = pg_page_clicks_reach($counted[$id]['depth'] ?? array())[10];
            }
        }
    }

    return $figures;
}

/**
 * The names the home page is recorded under, lower-cased: the root's
 * aliases and the name of every page marked as home. An empty name is none
 * of them: it is a visit that never showed a page.
 *
 * @return array
 */
function pg_visitors_content_home_names()
{
    $names = array('/', 'index.php', 'example.com/');
    $rows = db_items("SELECT page_name FROM page WHERE page_home = 'yes'");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $names[] = (string) $row['page_name'];
    }

    return pg_visitors_content_lower_names($names);
}

/**
 * Names trimmed and lower-cased, without repeats. Pure.
 *
 * @param array $names
 * @return array
 */
function pg_visitors_content_lower_names(array $names)
{
    $out = array();

    foreach ($names as $name) {
        $name = trim((string) $name);
        $out[] = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }

    return array_values(array_unique($out));
}

/**
 * Landing page rows added up by page: every home name is one row with the
 * value '', the rest meet without regard to case, the first spelling kept;
 * largest first, then by name. A row with an empty name is left out: the
 * visit ended before a page was drawn ("Page cannot be found.", a redirect,
 * a page the visitor may not open), so it landed on no page, and folding it
 * into the home page gave the home page more visits than views. Pure.
 *
 * @param array $rows       pg_visitor_breakdown('landing_page_name') rows
 * @param array $home_names pg_visitors_content_home_names()
 * @return array lower-cased value => array('value', 'visits', 'forms', 'orders')
 */
function pg_visitors_content_fold_landing(array $rows, array $home_names)
{
    $out = array();

    foreach ($rows as $row) {
        $value = trim((string) $row['value']);

        if ($value === '') {
            continue;
        }

        $key = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);

        if (in_array($key, $home_names, true)) {
            $key = '';
            $value = '';
        }

        if (!isset($out[$key])) {
            $out[$key] = array('value' => $value, 'visits' => 0, 'forms' => 0, 'orders' => 0);
        }

        $out[$key]['visits'] += isset($row['visits']) ? (int) $row['visits'] : 0;
        $out[$key]['forms'] += isset($row['forms_submitted']) ? (int) $row['forms_submitted'] : 0;
        $out[$key]['orders'] += isset($row['orders_completed']) ? (int) $row['orders_completed'] : 0;
    }

    uasort($out, function ($a, $b) {
        if ($a['visits'] !== $b['visits']) {
            return ($a['visits'] > $b['visits']) ? -1 : 1;
        }

        return strcmp($a['value'], $b['value']);
    });

    return $out;
}

/**
 * The landing page list: the home page folded, the earlier period's visits
 * beside each page, cut to the limit. Pure.
 *
 * @param array      $rows        pg_visitor_breakdown('landing_page_name') rows now
 * @param array|null $before_rows the earlier period's rows, null when not compared
 * @param array      $home_names  pg_visitors_content_home_names()
 * @param int        $limit
 * @return array list of array('value', 'home' => bool, 'visits', 'forms',
 *               'orders', 'before' => int|null)
 */
function pg_visitors_content_landing_rows(array $rows, $before_rows, array $home_names, $limit)
{
    $before = is_array($before_rows) ? pg_visitors_content_fold_landing($before_rows, $home_names) : null;
    $out = array();

    foreach (pg_visitors_content_fold_landing($rows, $home_names) as $key => $row) {
        if ($row['visits'] <= 0) {
            continue;
        }

        $key = (string) $key;

        $out[] = $row + array(
            'home'   => ($key === ''),
            'before' => is_array($before) ? (isset($before[$key]) ? $before[$key]['visits'] : 0) : null,
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * Landing rows with the record each record address names, as 'record'
 * (pg_visitor_record_keys()) or null, cut to the limit; the record of an
 * address is the one the content rollup counted views of under it in the
 * window. A user (role 3) gets no row of a record they are not told by name
 * (pg_content_named()), nor of an address whose record is not known, unless
 * a page has that name.
 *
 * @param array $rows   pg_visitors_content_landing_rows()
 * @param array $window pg_visitors_content_window()
 * @param array $user   id, role
 * @param int   $limit
 * @return array
 */
function pg_visitors_content_landing_records(array $rows, array $window, $user, $limit)
{
    $keys = array();
    $home_names = pg_visitor_pages_home_names();

    foreach ($rows as $index => $row) {
        $rows[$index]['record'] = null;
        $key = pg_visitor_page_key((string) $row['value'], $home_names);

        if (!$row['home'] && pg_visitor_record_is_address($key)) {
            $keys[$index] = $key;
        }
    }

    if (!$keys) {
        return array_slice($rows, 0, $limit);
    }

    $map = pg_visitor_record_key_map(pg_visitor_record_views_read($window['first'], $window['last'], $window['last_hour']), $home_names);

    if ((int) $user['role'] >= 3) {
        $named = pg_content_named($user, array('form' => array_values(array_intersect_key($map, array_flip($keys)))));
        $unknown = array();

        foreach ($keys as $index => $key) {
            if (!isset($map[$key])) {
                $unknown[$index] = (string) $rows[$index]['value'];
            } elseif (!isset($named['form'][$map[$key]])) {
                unset($rows[$index], $keys[$index]);
            }
        }

        $pages = $unknown ? pg_visitors_content_page_names($unknown) : array();

        foreach ($unknown as $index => $value) {
            if (!in_array(pg_visitors_content_lower_names(array($value))[0], $pages, true)) {
                unset($rows[$index], $keys[$index]);
            }
        }
    }

    $rows = array_slice($rows, 0, $limit, true);
    $keys = array_intersect_key($keys, $rows);
    $records = pg_visitor_record_keys(array_values($keys), $map);

    foreach ($keys as $index => $key) {
        $rows[$index]['record'] = isset($records[$key]) ? $records[$key] : null;
    }

    return array_values($rows);
}

/**
 * Those of the names a page has, lower-cased.
 *
 * @param array $names not empty
 * @return array
 */
function pg_visitors_content_page_names(array $names)
{
    return pg_visitors_content_lower_names((array) db_values("SELECT page_name FROM page WHERE page_name IN ('" . implode("', '", array_map('e', $names)) . "')"));
}

/**
 * The address of a landing page on the site.
 *
 * @param string $value the recorded name, '' for the home page
 * @return string
 */
function pg_visitors_content_landing_url($value)
{
    $base = (defined('URL_SCHEME') ? URL_SCHEME : '')
        . (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
        . (defined('PATH') ? PATH : '/');

    return $base . (($value !== '') ? encode_url_path(ltrim($value, '/')) : '');
}

/**
 * A landing row as a row of the table: the name, the link and the second
 * line of the page or of the record its address names.
 *
 * @param array $row pg_visitors_content_landing_records()
 * @return array label, url, address, group, now, before, forms, orders
 */
function pg_visitors_content_landing_row(array $row)
{
    $record = $row['record'] ?? null;
    $label = $row['home'] ? lang('Homepage') : $row['value'];
    $url = pg_visitors_content_landing_url($row['value']);

    if (is_array($record)) {
        $label = ($record['title'] !== '') ? $record['title'] : '/' . ltrim($row['value'], '/');
        $url = pg_visitor_record_address_url(pg_visitor_records_base(), $row['value'], $record['reference_code']);
    } elseif (!$row['home'] && pg_visitor_record_is_address($row['value'])) {
        // A record's address no record answers any more: the address.
        $url = pg_visitor_record_address_url(pg_visitor_records_base(), $row['value']);
    }

    return array(
        'label'   => $label,
        'url'     => $url,
        'address' => '/' . ltrim($row['value'], '/'),
        'group'   => is_array($record) ? $record['form_name'] : '',
        'now'     => $row['visits'],
        'before'  => (int) $row['before'],
        'forms'   => $row['forms'],
        'orders'  => $row['orders'],
    );
}

/**
 * The landing pages of the period, folded, the words asked for among them.
 *
 * @param array  $period pg_visitor_period()
 * @param array  $user   id, role
 * @param string $search
 * @return array[] pg_visitors_content_landing_row()
 */
function pg_visitors_content_landing(array $period, array $user, $search)
{
    // The breakdown's last moment is counted; the period's to_ts is not.
    $now = pg_visitor_breakdown('landing_page_name', (int) $period['from_ts'], (int) $period['to_ts'] - 1, PG_VISITORS_CONTENT_DEPTH);
    $before = pg_visitor_breakdown('landing_page_name', (int) $period['previous_from_ts'], (int) $period['previous_to_ts'] - 1, PG_VISITORS_CONTENT_DEPTH);
    $rows = pg_visitors_content_landing_rows(is_array($now) ? $now['rows'] : array(), is_array($before) ? $before['rows'] : array(), pg_visitors_content_home_names(), PG_VISITORS_CONTENT_DEPTH);
    $rows = array_map('pg_visitors_content_landing_row', pg_visitors_content_landing_records($rows, pg_visitors_content_window($period['from_ts'], $period['to_ts']), $user, PG_VISITORS_CONTENT_DEPTH));

    return array_values(array_filter($rows, function ($row) use ($search) {
        return ($search === '') || (mb_stripos($row['label'] . ' ' . $row['address'], $search, 0, 'UTF-8') !== false);
    }));
}

/**
 * What the tab shows, before any list is cut: the rows by kind, the rights
 * judged once for all of them, and the reader's choice.
 *
 * @param array $period  pg_visitor_period()
 * @param array $user    id, role, manage_ecommerce
 * @param array $request $_GET
 * @return array kinds (kind => label), lists, named, collections (form page
 *               id => name), choice, rows (the chosen kind's, in order)
 */
function pg_visitors_content_data(array $period, array $user, array $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $shop = defined('ECOMMERCE') && (ECOMMERCE === true);
    $read = pg_visitors_content_read($period, $shop);
    $ids = pg_visitors_content_ids($read) + array('form' => array(), 'product' => array());
    $named = pg_content_named($user, array('form' => $ids['form'], 'product' => $ids['product']));
    $unnamed = ((int) $user['role'] < 3) ? array_diff_key($ids['form'], $named['form']) : array();
    $other = $unnamed ? array_fill_keys(array_map('intval', (array) db_values("SELECT id FROM forms WHERE id IN (" . implode(',', $unnamed) . ")")), true) : array();

    if (!empty($ids['product_group'])) {
        $groups = array_flip(array_map('intval', (array) db_values("SELECT id FROM product_groups WHERE id IN (" . implode(',', $ids['product_group']) . ")")));
        $read = array_filter($read, function ($row) use ($groups) {
            return ($row['item_type'] !== 'product_group') || isset($groups[$row['item_id']]);
        });
    }

    $lists = pg_visitors_content_split($read, $named, $other, pg_visitor_records_home_ids());

    // The table lists what the period saw; what fell to nothing is on a card.
    $seen = array();

    foreach ($lists as $kind => $rows) {
        $seen[$kind] = array_values(array_filter($rows, function ($row) {
            return $row['now'] > 0;
        }));
    }

    $context = pg_form_content_context();
    $kinds = array('page' => lang('Pages'));

    if ($seen['article'] || $lists['article'] || $context['blog_page_id'] || ($context['collections'] && db_value("SELECT 1 FROM custom_form_pages WHERE collection = '1' LIMIT 1"))) {
        $kinds['article'] = lang('Articles');
    }

    if ($shop) {
        $kinds['product'] = lang('Products');
    }

    $kinds['landing'] = lang('Landing pages');
    $first = $seen['article'] ? array('article') : array();
    $kind = pg_visitors_content_choice($request, array_merge($first, array_keys($kinds)), array())['kind'];
    $names = array();
    $members = array();

    if ($kind === 'article') {
        $collections = array_unique(array_column($seen['article'], 'collection'));
        $names = $collections ? array_column((array) db_items("SELECT page_id, form_name FROM custom_form_pages WHERE page_id IN (" . implode(',', $collections) . ") ORDER BY form_name"), 'form_name', 'page_id') : array();
    } elseif ($kind === 'product') {
        list($names, $members) = pg_visitors_content_members(pg_visitors_content_ids($seen['product']));
    }

    $choice = pg_visitors_content_choice($request, array_merge($first, array_keys($kinds)), array_keys($names));

    // Without an earlier figure on the screen there is no change to order by.
    if (!$period['compare'] && ($choice['sort'] === 'change')) {
        $choice['sort'] = 'views';
    }

    if ($choice['kind'] === 'landing') {
        $rows = pg_visitors_content_landing($period, $user, $choice['search']);
    } else {
        $rows = $seen[$choice['kind']];

        if ($choice['collection']) {
            $rows = array_values(array_filter($rows, function ($row) use ($choice, $members) {
                if ($row['item_type'] === 'product') {
                    return isset($members[$choice['collection']][$row['item_id']]);
                }

                return (($row['item_type'] === 'product_group') ? $row['item_id'] : $row['collection']) === $choice['collection'];
            }));
        }

        $rows = pg_visitors_content_search($rows, $choice['search']);
    }

    return array(
        'kinds'       => $kinds,
        'counts'      => array_map('count', $seen),
        'lists'       => $lists,
        'named'       => $named,
        'collections' => $names,
        'choice'      => $choice,
        'rows'        => pg_visitors_content_sort($rows, $choice['sort'], $choice['up']),
    );
}

/**
 * The rows of the four cards: the rule of the dashboard's Content moves card
 * (pg_content_move()) on the chosen period.
 *
 * @param array $data   pg_visitors_content_data()
 * @param array $period pg_visitor_period()
 * @return array article, product (those the site has) => rising, falling
 */
function pg_visitors_content_moves(array $data, array $period)
{
    $moves = array();
    $lists = array();

    foreach (array('article' => 'form', 'product' => 'product') as $kind => $type) {
        if (!isset($data['kinds'][$kind])) {
            continue;
        }

        $views = array();

        // A product group is in the table alone.
        foreach ($data['lists'][$kind] as $row) {
            if ($row['item_type'] === $type) {
                $views[] = $row + array('type' => $type, 'id' => $row['item_id']);
            }
        }

        $rows = pg_content_moves_candidates($views)[$type];
        $named = array_intersect_key($data['named'][$type], $rows);
        $rows = ($kind === 'article') ? pg_content_moves_articles($rows, $named, $period) : pg_content_moves_products($rows, $named, $period);
        $moves[$kind] = array();

        foreach (pg_content_moves_pick($rows, PG_VISITORS_CONTENT_CARD_ROWS) as $way => $list) {
            $lists[$kind . ' ' . $way] = $list;
        }
    }

    foreach (pg_content_moves_names($lists) as $name => $list) {
        list($kind, $way) = explode(' ', $name);
        $moves[$kind][$way] = $list;
    }

    return $moves;
}

/**
 * One card of risen or fallen records. Pure but for lang().
 *
 * @param string  $kind   article, product
 * @param string  $way    rising, falling
 * @param array[] $rows   pg_visitors_content_moves(), with url and group
 * @param array   $period pg_visitor_period()
 * @param bool    $told   the earlier period has views to compare with
 * @return string HTML
 */
function pg_visitors_content_card($kind, $way, array $rows, array $period, $told)
{
    $words = array(
        'article' => array('rising' => array(lang('Rising articles'), lang('No article rose enough to be listed.')), 'falling' => array(lang('Falling articles'), lang('No article fell enough to be listed.'))),
        'product' => array('rising' => array(lang('Rising products'), lang('No product rose enough to be listed.')), 'falling' => array(lang('Falling products'), lang('No product fell enough to be listed.'))),
    );
    list($title, $none) = $words[$kind][$way];
    $rising = ($way === 'rising');
    $lines = array();

    foreach ($rows as $row) {
        $line = pg_dashboard_v2_moves_row($row);
        $line['text'] = $row['label'];
        $line['note'] = $row['group'];
        $line['url'] = $row['url'];
        $line['label'] = lang(array('string' => 'Views: {var:1}, in the earlier period: {var:2}', 'vars' => array(pg_format_number($row['now'], 0), pg_format_number($row['before'], 0))));
        $lines[] = $line;
    }

    $id = 'pg_visitors_' . $kind . '_' . $way;

    return '
            <section class="pg-card pg-visitors-card" aria-labelledby="' . $id . '">
                ' . pg_visitors_card_head($id, $title, lang('Views') . ' · ' . pg_visitors_against($period), '', '<span class="pg-icon-tile pg-tone-' . ($rising ? 'teal' : 'rose') . '" aria-hidden="true"><i class="bi bi-graph-' . ($rising ? 'up' : 'down') . '-arrow"></i></span>') . '
                ' . ($lines ? pg_visitors_moves_list($lines) : pg_visitors_empty($told ? $none : lang('Too few views in the earlier period to compare with.'))) . '
            </section>';
}

/**
 * The four cards and the line that says when a record is on them. '' for a
 * site with neither articles nor products.
 *
 * @param array $moves  pg_visitors_content_moves(), the rows with url, group
 * @param array $data   pg_visitors_content_data()
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_content_cards(array $moves, array $data, array $period)
{
    if (!$moves) {
        return '';
    }

    $cards = '';

    foreach ($moves as $kind => $ways) {
        $told = array_sum(array_column(array_filter($data['lists'][$kind], function ($row) {
            return $row['item_type'] !== 'product_group';
        }), 'before')) >= PG_CONTENT_MOVE_BEFORE;

        foreach ($ways as $way => $rows) {
            $cards .= pg_visitors_content_card($kind, $way, $rows, $period, $told);
        }
    }

    $rule = lang(array('string' => 'A record is rising or falling when its views differ by at least {var:1}% and at least {var:2} views from the earlier period. Records with fewer than {var:3} earlier views are left out. New: published in this period.', 'vars' => array(PG_CONTENT_MOVE_PERCENT, PG_CONTENT_MOVE_VIEWS, PG_CONTENT_MOVE_BEFORE)));

    return '
        <div class="pg-visitors-pair">' . $cards . '
        </div>
        <p class="pg-visitors-rule"><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . h($rule) . '</span></p>';
}

/**
 * The head of the records table: the kind, the collection, the search and
 * the export. Pure but for lang().
 *
 * @param array $data   pg_visitors_content_data()
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_content_head(array $data, array $period)
{
    $choice = $data['choice'];
    $kinds = '';

    foreach ($data['kinds'] as $kind => $label) {
        $chosen = ($kind === $choice['kind']);
        $kinds .= '<a class="pg-seg-item' . ($chosen ? ' is-active' : '') . '" href="' . h(pg_visitors_content_url($period, $choice, array('kind' => $kind, 'collection' => 0, 'search' => ''))) . '"' . ($chosen ? ' aria-current="true"' : '') . '>' . h($label)
            . (isset($data['counts'][$kind]) ? ' <span class="pg-seg-count">' . h(pg_format_number($data['counts'][$kind], 0)) . '</span>' : '') . '</a>';
    }

    $menu = '';

    if (count($data['collections']) > 1) {
        $items = '';

        foreach (array(0 => lang('All')) + $data['collections'] as $id => $name) {
            $chosen = ((int) $id === $choice['collection']);
            $items .= '<a class="menu-item" href="' . h(pg_visitors_content_url($period, $choice, array('collection' => (int) $id))) . '"' . ($chosen ? ' aria-current="true"' : '') . '>' . h($name) . ($chosen ? '<i class="bi bi-check2 ms-auto" aria-hidden="true"></i>' : '') . '</a>';
        }

        $chosen = array($choice['collection'] ? $data['collections'][$choice['collection']] : lang('All'));
        $menu = '<span class="pg-menu-wrap"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="menu" data-bs-container="body" aria-expanded="false"><span class="pg-visitors-collection">'
            . h(($choice['kind'] === 'product') ? lang(array('string' => 'Group: {var:1}', 'vars' => $chosen)) : lang(array('string' => 'Collection: {var:1}', 'vars' => $chosen))) . '</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button><div class="menu pg-visitors-collections">' . $items . '</div></span>';
    }

    $words = array('page' => lang('Search pages'), 'article' => lang('Search articles'), 'product' => lang('Search products'), 'landing' => lang('Search landing pages'));
    $word = h($words[$choice['kind']]);
    $hidden = '';
    parse_str((string) parse_url(pg_visitors_content_url($period, $choice, array('search' => '')), PHP_URL_QUERY), $kept);

    foreach ($kept as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }

    $export = h(lang('Export'));

    return '
            <header class="pg-report-frame-head pg-visitors-records-head">
                <h2 class="pg-report-frame-title" id="content_records_heading">' . h(lang(array('string' => 'Records (of a list)', 'if_known' => true)) ?? lang('Records')) . '</h2>
                <nav class="pg-visitors-tabs" aria-label="' . h(lang('Kind of record')) . '"><div class="pg-seg">' . $kinds . '</div></nav>' . $menu . '
                <form class="pg-visitors-records-search" method="get" action="visitors.php#content_records" role="search">' . $hidden . '
                    <label class="pg-input pg-input-sm"><i class="bi bi-search" aria-hidden="true"></i><input type="search" name="content_search" value="' . h($choice['search']) . '" maxlength="100" placeholder="' . $word . '" aria-label="' . $word . '"></label>
                </form>
                <a class="pg-icon-button pg-icon-button-sm" href="' . h(pg_visitors_content_url($period, $choice, array('export' => true))) . '" title="' . $export . '" aria-label="' . $export . '"><i class="bi bi-download" aria-hidden="true"></i></a>
            </header>';
}

/**
 * The links to the pages of the table; '' when one page holds every row.
 * Pure but for lang().
 *
 * @param array $period pg_visitor_period()
 * @param array $choice pg_visitors_content_choice()
 * @param int   $total
 * @return string HTML
 */
function pg_visitors_content_pager(array $period, array $choice, $total)
{
    if ($total <= PG_VISITORS_CONTENT_ROWS) {
        return '';
    }

    $page = $choice['page'];
    $first = ($page - 1) * PG_VISITORS_CONTENT_ROWS + 1;
    $last = min($total, $page * PG_VISITORS_CONTENT_ROWS);
    $step = function ($to, $open, $icon, $label) use ($period, $choice) {
        $icon = '<i class="bi bi-chevron-' . $icon . '" aria-hidden="true"></i>';

        return $open
            ? '<a class="pg-icon-button pg-icon-button-sm" href="' . h(pg_visitors_content_url($period, $choice, array('page' => $to))) . '" title="' . h($label) . '" aria-label="' . h($label) . '">' . $icon . '</a>'
            : '<span class="pg-icon-button pg-icon-button-sm disabled" aria-hidden="true">' . $icon . '</span>';
    };

    return '
            <nav class="pg-visitors-records-pages" aria-label="' . h(lang('Pages')) . '"><span class="pg-text-meta">' . h(lang(array('string' => '{var:1}–{var:2} of {var:3}', 'vars' => array(pg_format_number($first, 0), pg_format_number($last, 0), pg_format_number($total, 0))))) . '</span>'
        . $step($page - 1, $page > 1, 'left', lang('Previous page')) . $step($page + 1, $last < $total, 'right', lang('Next page')) . '</nav>';
}

/**
 * The records table.
 *
 * @param array   $data   pg_visitors_content_data()
 * @param array[] $rows   the rows of the page shown, named
 * @param array   $period pg_visitor_period()
 * @param array   $new    record id => true, those published in the period
 * @return string HTML
 */
function pg_visitors_content_records(array $data, array $rows, array $period, array $new)
{
    $choice = $data['choice'];
    $landing = ($choice['kind'] === 'landing');
    $shop = $landing && isset($data['kinds']['product']);
    $names = array('page' => lang('Page'), 'article' => lang('Article'), 'product' => lang('Product'), 'landing' => lang('Page'));
    $sorted = function ($sort, $label) use ($period, $choice) {
        $on = ($choice['sort'] === $sort);
        $url = pg_visitors_content_url($period, $choice, array('sort' => $sort, 'up' => $on && !$choice['up']));

        return '<th scope="col" class="text-end"' . ($on ? ' aria-sort="' . ($choice['up'] ? 'ascending' : 'descending') . '"' : '') . '><a href="' . h($url) . '">' . h($label)
            . ($on ? '<i class="bi bi-arrow-' . ($choice['up'] ? 'up' : 'down') . '" aria-hidden="true"></i>' : '') . '</a></th>';
    };
    $plain = function ($label) {
        return '<th scope="col" class="text-end">' . h($label) . '</th>';
    };
    $quiet = function ($text) {
        return '<td class="text-end pg-visitors-quiet">' . (($text === null) ? '<span aria-hidden="true">–</span><span class="visually-hidden">' . h(lang('Not measured yet')) . '</span>' : h($text)) . '</td>';
    };
    $head = '<th scope="col">' . h($names[$choice['kind']]) . '</th>' . ($landing ? '' : '<th scope="col">' . h(lang('Trend')) . '</th>')
        . $sorted('views', $landing ? lang('Visits') : lang('Views')) . ($period['compare'] ? $sorted('change', lang('Change vs. earlier')) : '')
        . ($landing ? $plain(lang('Forms')) . ($shop ? $plain(lang('Orders')) : '') : $plain(lang('Clicks')) . $plain(lang('Scrolled to the end')));
    $figures = $landing ? array() : pg_visitors_content_figures($rows, pg_visitors_content_window($period['from_ts'], $period['to_ts']));
    $body = '';

    foreach ($rows as $row) {
        $name = '<span class="pg-visitors-record-name" title="' . h($row['label']) . '">' . h($row['label']) . '</span>';
        $note = implode(' · ', array_filter(array($row['group'], (ltrim($row['address'], '/') === ltrim($row['label'], '/')) ? '' : $row['address']), 'strlen'));
        $name .= ($note !== '') ? '<small title="' . h($note) . '">' . h($note) . '</small>' : '';
        $change = pg_visitors_change_cell($row['now'], $row['before'])['html'];

        if (!$landing) {
            $own = $figures[$row['item_type']][($row['item_type'] === '') ? $row['page_id'] : $row['item_id']] ?? array('points' => array(), 'clicks' => null, 'end' => null);

            if (in_array($row['item_type'], array('form', 'product'), true) && isset($new[$row['item_id']])) {
                $change = '<span class="pg-pill pg-tone-blue">' . h(lang('New')) . '</span>';
            }
        }

        $body .= '
                    <tr><th scope="row">' . (($row['url'] !== '') ? '<a href="' . h($row['url']) . '" target="_blank" rel="noopener">' . $name . '</a>' : $name) . '</th>'
            . ($landing ? '' : '<td>' . pg_visitors_content_line($own['points']) . '</td>')
            . '<td class="text-end">' . h(pg_format_number($row['now'], 0)) . '</td>' . ($period['compare'] ? '<td class="text-end">' . $change . '</td>' : '')
            . ($landing
                ? $quiet(pg_format_number($row['forms'], 0)) . ($shop ? $quiet(pg_format_number($row['orders'], 0)) : '')
                : $quiet(($own['clicks'] === null) ? null : pg_format_number($own['clicks'], 0)) . $quiet(($own['end'] === null) ? null : pg_visitors_percent($own['end'] * 100, 0))) . '</tr>';
    }

    return '
        <section class="pg-card pg-report-frame pg-visitors-records" id="content_records" aria-labelledby="content_records_heading">' . pg_visitors_content_head($data, $period)
        . (($body !== '') ? '
            <div class="pg-report-frame-body" role="region" tabindex="0" aria-labelledby="content_records_heading">
                <table class="pg-report-table">
                    <thead><tr>' . $head . '</tr></thead>
                    <tbody>' . $body . '
                    </tbody>
                </table>
            </div>' : pg_visitors_empty((($choice['search'] !== '') || $choice['collection']) ? lang('No record matches.') : '')) . pg_visitors_content_pager($period, $choice, count($data['rows'])) . '
        </section>';
}

/**
 * Those of the shown articles and products published in the period.
 *
 * @param array   $data   pg_visitors_content_data()
 * @param array[] $rows   the rows shown
 * @param array   $period pg_visitor_period()
 * @return array item id => true
 */
function pg_visitors_content_new(array $data, array $rows, array $period)
{
    $types = array('article' => 'form', 'product' => 'product');
    $kind = $data['choice']['kind'];

    if (!isset($types[$kind])) {
        return array();
    }

    $by_id = array();

    foreach ($rows as $row) {
        if ($row['item_type'] === $types[$kind]) {
            $by_id[$row['item_id']] = $row + array('type' => $types[$kind], 'id' => $row['item_id']);
        }
    }

    $named = array_intersect_key($data['named'][$types[$kind]], $by_id);
    $rows = ($kind === 'article') ? pg_content_moves_articles($by_id, $named, $period) : pg_content_moves_products($by_id, $named, $period);

    return array_fill_keys(array_column(array_filter($rows, function ($row) {
        return $row['is_new'];
    }), 'id'), true);
}

/**
 * The content section: the cards of what rose and fell, and the records
 * table.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_section_content(array $period, array $user)
{
    if (!function_exists('pg_visitor_breakdown') || !function_exists('pg_visitor_label_content_rows')) {
        return '';
    }

    $data = pg_visitors_content_data($period, $user, $_GET);
    $data['choice']['page'] = min($data['choice']['page'], max(1, (int) ceil(count($data['rows']) / PG_VISITORS_CONTENT_ROWS)));
    $shown = array_slice($data['rows'], ($data['choice']['page'] - 1) * PG_VISITORS_CONTENT_ROWS, PG_VISITORS_CONTENT_ROWS);
    $moves = pg_visitors_content_moves($data, $period);

    // The names of the cards' rows and of the table's are read together.
    $named = ($data['choice']['kind'] === 'landing') ? array() : $shown;
    $table = count($named);

    foreach ($moves as $ways) {
        foreach ($ways as $rows) {
            $named = array_merge($named, $rows);
        }
    }

    $named = pg_visitors_content_names($named);
    $next = $table;

    foreach ($moves as $kind => $ways) {
        foreach ($ways as $way => $rows) {
            $moves[$kind][$way] = array_slice($named, $next, count($rows));
            $next += count($rows);
        }
    }

    $shown = $table ? array_slice($named, 0, $table) : $shown;

    return '
        <section id="' . pg_visitors_anchor('content') . '" class="pg-visitors-section pg-visitors-content is-bare" aria-label="' . h(lang('Content')) . '">'
        . pg_visitors_content_cards($moves, $data, $period)
        . pg_visitors_content_records($data, $shown, $period, pg_visitors_content_new($data, $shown, $period)) . '
        </section>';
}

/**
 * The records table as a file, with the reader's choices and every row; ends
 * the request.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 */
function pg_visitors_content_export(array $period, array $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');

    $data = pg_visitors_content_data($period, $user, $_GET);
    $landing = ($data['choice']['kind'] === 'landing');
    $shop = $landing && isset($data['kinds']['product']);
    $window = pg_visitors_content_window($period['from_ts'], $period['to_ts']);
    $head = array_merge(
        array(lang('Name'), lang('Kind'), lang('Address'), lang('Group'), $landing ? lang('Visits') : lang('Views')),
        $period['compare'] ? array(lang('Earlier period'), lang('Change vs. earlier') . ' (%)') : array(),
        $landing ? array_merge(array(lang('Forms')), $shop ? array(lang('Orders')) : array()) : array(lang('Clicks'), lang('Scrolled to the end') . ' (%)')
    );

    // Each row says what it is, so nobody adds a group's views to its products'.
    $words = array('' => lang('Page'), 'form' => ($data['choice']['kind'] === 'article') ? lang('Article') : lang('Record'), 'product' => lang('Product'), 'product_group' => lang('Product group'));

    pg_list_excel_capture(array_fill(4, count($head) - 4, 'number'), $data['kinds'][$data['choice']['kind']]);
    pg_export_hold_start();
    echo "\xEF\xBB\xBF" . pg_csv_export_line($head, array());

    foreach (array_chunk($data['rows'], 500) as $rows) {
        $rows = $landing ? $rows : pg_visitors_content_names($rows);
        $figures = $landing ? array() : pg_visitors_content_figures($rows, $window, false);

        foreach ($rows as $row) {
            $own = $landing ? array() : ($figures[$row['item_type']][($row['item_type'] === '') ? $row['page_id'] : $row['item_id']] ?? array('clicks' => null, 'end' => null));
            echo pg_csv_export_line(array_merge(
                array($row['label'], $words[$row['item_type'] ?? ''], $row['address'], (($row['item_type'] ?? '') === 'product_group') ? '' : $row['group'], $row['now']),
                $period['compare'] ? array($row['before'], pg_visitors_change_data($row['now'], $row['before'])['percent']) : array(),
                $landing ? array_merge(array($row['forms']), $shop ? array($row['orders']) : array()) : array($own['clicks'], ($own['end'] === null) ? null : round($own['end'] * 100))
            ), array(0, 1, 2, 3));
        }
    }

    pg_export_hold_ready();
    log_activity(lang('visitors content was exported'), $_SESSION['sessionusername']);
    pg_export_hold_send(pg_csv_download_headers('visitors-content-' . $data['choice']['kind'] . '-' . $period['from'] . '-' . $period['to'] . '.csv'));
    exit();
}
