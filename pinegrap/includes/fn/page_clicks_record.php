<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the clicks and scrolling counter (page_click_daily) keeps of single
 * records: an article's, a product's or a product group's days, its most
 * clicked elements and the pages that showed it, over all of them. The rows
 * of a record are asked for by the record, which its own index
 * (idx_item_kind_day) answers; nothing here adds up every record of a page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * One record's counted days, without its elements' names.
 *
 * @param array  $item   type and id
 * @param string $from   Y-m-d
 * @param string $to     Y-m-d
 * @param string $device '' for all
 * @return array[] each day, kind, depth, hits
 */
function pg_page_clicks_record_days(array $item, $from, $to, $device = '')
{
    $where = pg_page_clicks_where_sql($from, $to, $device);

    if (($where === '') || !pg_page_clicks_item($item)['id'] || !pg_page_clicks_ready() || !pg_page_clicks_records_ready()) {
        return array();
    }

    $rows = db_items("SELECT day, kind, depth, SUM(hits) AS hits FROM page_click_daily"
        . " WHERE kind IN ('view', 'depth', 'element', 'other', 'rage', 'dead') AND " . $where . pg_page_clicks_item_sql($item)
        . " GROUP BY day, kind, depth");

    return is_array($rows) ? $rows : array();
}

/**
 * The figures of the days of a window. Pure.
 *
 * @param array[] $rows pg_page_clicks_record_days()
 * @param string  $from Y-m-d
 * @param string  $to   Y-m-d
 * @return array views, clicks, rage, dead, depths (tenth => views), days
 *               (Y-m-d => views, clicks)
 */
function pg_page_clicks_record_sums(array $rows, $from, $to)
{
    $sums = array('views' => 0, 'clicks' => 0, 'rage' => 0, 'dead' => 0, 'depths' => array(), 'days' => array());
    $names = array('view' => 'views', 'element' => 'clicks', 'other' => 'clicks', 'rage' => 'rage', 'dead' => 'dead');

    foreach ($rows as $row) {
        $day = (string) $row['day'];
        $hits = (int) $row['hits'];

        if (($day < $from) || ($day > $to)) {
            continue;
        }

        if ($row['kind'] === 'depth') {
            $tenth = (int) $row['depth'];
            $sums['depths'][$tenth] = ($sums['depths'][$tenth] ?? 0) + $hits;
            continue;
        }

        if (!isset($names[$row['kind']])) {
            continue;
        }

        $name = $names[$row['kind']];
        $sums[$name] += $hits;

        if (($name === 'views') || ($name === 'clicks')) {
            $sums['days'][$day] = ($sums['days'][$day] ?? array('views' => 0, 'clicks' => 0));
            $sums['days'][$day][$name] += $hits;
        }
    }

    return $sums;
}

/**
 * One record's most clicked elements, on every page that showed it.
 *
 * @param array  $item   type and id
 * @param string $from
 * @param string $to
 * @param string $device
 * @param int    $limit
 * @return array[] each area, role, url, label, clicks
 */
function pg_page_clicks_record_elements(array $item, $from, $to, $device, $limit)
{
    $where = pg_page_clicks_where_sql($from, $to, $device);

    if (($where === '') || !pg_page_clicks_item($item)['id'] || !pg_page_clicks_ready() || !pg_page_clicks_records_ready()) {
        return array();
    }

    $rows = db_items("SELECT area, role, url, label, SUM(hits) AS clicks FROM page_click_daily"
        . " WHERE kind = 'element' AND " . $where . pg_page_clicks_item_sql($item)
        . " GROUP BY area, role, url, label ORDER BY clicks DESC, label LIMIT " . max(1, (int) $limit));

    return is_array($rows) ? $rows : array();
}

/**
 * The share of a page's measured views that reached its end, all its records
 * together: the page's own rows hold them, so no record is added up.
 *
 * @param int    $page_id
 * @param string $from
 * @param string $to
 * @param string $device
 * @return float|null 0-1
 */
function pg_page_clicks_page_end($page_id, $from, $to, $device = '')
{
    $where = pg_page_clicks_where_sql($from, $to, $device);

    if (($where === '') || ((int) $page_id <= 0) || !pg_page_clicks_ready()) {
        return null;
    }

    $rows = db_items("SELECT depth, SUM(hits) AS hits FROM page_click_daily WHERE kind = 'depth' AND " . $where
        . pg_page_clicks_own_sql() . ' AND page_id = ' . (int) $page_id . ' GROUP BY depth');

    return pg_page_clicks_reach(array_column(is_array($rows) ? $rows : array(), 'hits', 'depth'))[10];
}

/**
 * The clicks of pages, their own rows alone.
 *
 * @param int[]  $page_ids
 * @param string $from
 * @param string $to
 * @param string $device
 * @return array page id => clicks
 */
function pg_page_clicks_sums(array $page_ids, $from, $to, $device = '')
{
    $where = pg_page_clicks_where_sql($from, $to, $device);
    $page_ids = array_filter(array_map('intval', $page_ids));

    if (($where === '') || !$page_ids || !pg_page_clicks_ready()) {
        return array();
    }

    $rows = db_items("SELECT page_id, SUM(hits) AS hits FROM page_click_daily WHERE kind IN ('element', 'other') AND " . $where
        . pg_page_clicks_own_sql() . ' AND page_id IN (' . implode(',', $page_ids) . ') GROUP BY page_id');

    return array_map('intval', array_column(is_array($rows) ? $rows : array(), 'hits', 'page_id'));
}

/**
 * The views and clicks of records on the pages that showed them.
 *
 * @param array  $ids    type => ids, no more than are shown
 * @param int[]  $page_ids
 * @param string $from
 * @param string $to
 * @param string $device
 * @return array page id => "form.55" => array(views, clicks)
 */
function pg_page_clicks_records_on(array $ids, array $page_ids, $from, $to, $device = '')
{
    $where = pg_page_clicks_where_sql($from, $to, $device);
    $page_ids = array_filter(array_map('intval', $page_ids));
    $out = array();

    if (($where === '') || !$page_ids || !pg_page_clicks_ready() || !pg_page_clicks_records_ready()) {
        return $out;
    }

    foreach ($ids as $type => $list) {
        $list = array_filter(array_map('intval', $list));

        if (!$list || !pg_page_clicks_item(array('type' => $type, 'id' => 1))['id']) {
            continue;
        }

        $rows = db_items("SELECT page_id, item_id, SUM(CASE WHEN kind = 'view' THEN hits ELSE 0 END) AS views,"
            . " SUM(CASE WHEN kind = 'view' THEN 0 ELSE hits END) AS clicks FROM page_click_daily"
            . " WHERE item_type = '" . $type . "' AND item_id IN (" . implode(',', $list) . ") AND kind IN ('view', 'element', 'other') AND " . $where
            . ' AND page_id IN (' . implode(',', $page_ids) . ') GROUP BY page_id, item_id');

        foreach (is_array($rows) ? $rows : array() as $row) {
            $out[(int) $row['page_id']][$type . '.' . (int) $row['item_id']] = array('views' => (int) $row['views'], 'clicks' => (int) $row['clicks']);
        }
    }

    return $out;
}
