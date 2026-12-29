<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content section of the Visitors overview: the most viewed pages,
 * records (blog posts, collection records) ranked among them, products and
 * product groups from the content rollup (visitor_content_hourly), labelled
 * and linked as the dashboard's content list does
 * (pg_visitor_label_content_rows(), pg_visitor_record_rows()), and the
 * landing pages with their visits, forms and orders from
 * pg_visitor_breakdown(), every name of the home page folded into one row
 * and a record's address named by its title. A record the reader may not be
 * told by name has no row (pg_content_named(), the rule of the dashboard's
 * Content moves card). Each row carries the earlier period's figure.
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
 * How many rows a list shows.
 */
const PG_VISITORS_CONTENT_TOP = 10;

/**
 * How deep an earlier list, and a list that is folded before it is cut, is
 * read, so a row new in the top still finds its earlier figure.
 */
const PG_VISITORS_CONTENT_DEPTH = 200;

/**
 * How deep a list is read when records may leave it before it is cut
 * (pg_content_named_lists()).
 */
const PG_VISITORS_CONTENT_JUDGED = 5000;

/**
 * The content lists: the rollup's item type ('page' for a row without an
 * item, the records ranked among them) and the list's heading. Products
 * and groups only with commerce on.
 *
 * @param bool $ecommerce
 * @return array type => label
 */
function pg_visitors_content_kinds($ecommerce)
{
    $kinds = array('page' => lang('Pages'));

    if ($ecommerce) {
        $kinds['product'] = lang('Products');
        $kinds['product_group'] = lang('Product groups');
    }

    return $kinds;
}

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
 * The condition of a window on visitor_content_hourly, with its values.
 * Pure.
 *
 * @param array $window pg_visitors_content_window()
 * @return array array(SQL with ? places, list of values)
 */
function pg_visitors_content_dates(array $window)
{
    return array(
        "stat_date >= ? AND (stat_date < ? OR (stat_date = ? AND stat_hour <= ?))",
        array((string) $window['first'], (string) $window['last'], (string) $window['last'], (int) $window['last_hour']),
    );
}

/**
 * The most viewed content of one kind in a window, largest first. A page is
 * one row per page (by its id, by its recorded name when it has none); an
 * item is one row per item, whichever page showed it. The pages list holds
 * the records (form items) too, each one row ranked by its views.
 *
 * The views are added up by numbers alone and the names read for the rows
 * that made the list: a recorded name in the grouping made a temporary table
 * too wide for memory, ten times as slow on a site with many pages.
 *
 * @param string $kind   a key of pg_visitors_content_kinds()
 * @param array  $window pg_visitors_content_window()
 * @param int    $limit
 * @param bool   $names  false for rows that are only looked up by
 *                       pg_visitors_content_key(): page_name is then ''
 *                       where the row has an id
 * @return array list of array('page_id', 'page_name', 'item_type', 'item_id', 'views')
 */
function pg_visitors_content_read($kind, array $window, $limit, $names = true)
{
    $lists = pg_visitors_content_lists(array($kind => $limit), $window, $names);

    return $lists[$kind];
}

/**
 * The lists of pg_visitors_content_read() for several kinds, the names of
 * all of them read together.
 *
 * @param array $limits kind => limit
 * @param array $window pg_visitors_content_window()
 * @param bool  $names  as for pg_visitors_content_read()
 * @param array|null $user whose lists they are: a user (role 3) gets no row
 *                      of a record they are not told by name; null for
 *                      figures that show no name
 * @return array kind => rows
 */
function pg_visitors_content_lists(array $limits, array $window, $names = true, $user = null)
{
    $lists = array();
    $judged = is_array($user) && ((int) $user['role'] >= 3);

    foreach ($limits as $kind => $limit) {
        $lists[$kind] = pg_visitors_content_sums($kind, $window, $judged ? max((int) $limit, PG_VISITORS_CONTENT_JUDGED) : $limit);
    }

    if ($judged) {
        $lists = pg_content_named_lists($lists, $user);

        foreach ($limits as $kind => $limit) {
            $lists[$kind] = array_slice($lists[$kind], 0, max(1, (int) $limit));
        }
    }

    if ($names) {
        $lists = pg_visitors_content_names($lists, $window);
    }

    foreach ($lists as $kind => $rows) {
        foreach (array_keys($rows) as $index) {
            unset($lists[$kind][$index]['buckets']);
        }
    }

    return $lists;
}

/**
 * The rows of one list with their views, page_name '' where the row has an
 * id. 'buckets' is where the row's lines of the rollup lie: the first and
 * the last id and how many they are.
 *
 * @param string $kind   a key of pg_visitors_content_kinds()
 * @param array  $window pg_visitors_content_window()
 * @param int    $limit
 * @return array
 */
function pg_visitors_content_sums($kind, array $window, $limit)
{
    if (!function_exists('pg_visitor_rollup_ready') || !pg_visitor_rollup_ready()) {
        return array();
    }

    $limit = max(1, (int) $limit);
    list($dates, $values) = pg_visitors_content_dates($window);

    if ($kind === 'page') {
        $where = "((item_type = '' AND page_id > 0) OR (item_type = 'form' AND item_id > 0))";
        $record = "CASE WHEN item_type = 'form' THEN 1 ELSE 0 END";
        $number = "CASE WHEN item_type = 'form' THEN item_id ELSE page_id END";
    } else {
        // The type inside CONCAT() keeps the read on the index that begins
        // with the day and holds every column asked. The one that begins with
        // the type lacks the page: a row of the table is fetched for each of
        // its entries, five times as slow over a year.
        $where = "CONCAT(item_type, '') = '" . e($kind) . "' AND item_id > 0";
        $record = "1";
        $number = "item_id";
    }

    $result = db_q(
        "SELECT " . $record . " AS is_item, " . $number . " AS number, MAX(page_id) AS top_page_id, SUM(views) AS total_views,
             MIN(id) AS first_bucket, MAX(id) AS last_bucket, COUNT(*) AS buckets
         FROM visitor_content_hourly
         WHERE " . $where . " AND " . $dates . "
         GROUP BY " . (($kind === 'page') ? "is_item, " : '') . "number
         ORDER BY total_views DESC, top_page_id ASC, is_item ASC, number ASC
         LIMIT ?",
        array_merge($values, array($limit))
    );

    $rows = array();

    while ($result && ($row = @mysqli_fetch_assoc($result))) {
        $item = ((int) $row['is_item'] === 1);

        $rows[] = array(
            'page_id'   => (int) $row['top_page_id'],
            'page_name' => '',
            'item_type' => $item ? (($kind === 'page') ? 'form' : (string) $kind) : '',
            'item_id'   => $item ? (int) $row['number'] : 0,
            'views'     => (int) $row['total_views'],
            'buckets'   => array((int) $row['first_bucket'], (int) $row['last_bucket'], (int) $row['buckets']),
        );
    }

    // Pages without an id, one row a name: an hour holds one such bucket, so
    // they are few and the index on the page id finds them.
    if ($kind === 'page') {
        $result = db_q(
            "SELECT MAX(page_name) AS top_name, SUM(views) AS total_views
             FROM visitor_content_hourly
             WHERE item_type = '' AND page_id = 0 AND " . $dates . "
             GROUP BY page_name
             ORDER BY total_views DESC, top_name ASC
             LIMIT ?",
            array_merge($values, array($limit))
        );

        while ($result && ($row = @mysqli_fetch_assoc($result))) {
            $rows[] = array('page_id' => 0, 'page_name' => (string) $row['top_name'], 'item_type' => '', 'item_id' => 0, 'views' => (int) $row['total_views']);
        }

        $rows = pg_visitors_content_rank($rows, $limit);
    }

    return $rows;
}

/**
 * Content rows by views, largest first, then by page and item, cut to a
 * limit; equal rows keep their order. Pure.
 *
 * @param array $rows
 * @param int   $limit
 * @return array
 */
function pg_visitors_content_rank(array $rows, $limit)
{
    $rows = array_values($rows);
    $order = array();

    // The place in the list breaks a tie: PHP 7 does not sort stably.
    foreach ($rows as $place => $row) {
        $order[] = array(-(int) $row['views'], (int) $row['page_id'], (int) $row['item_id'], $place);
    }

    sort($order);

    $out = array();

    foreach (array_slice($order, 0, max(1, (int) $limit)) as $key) {
        $out[] = $rows[$key[3]];
    }

    return $out;
}

/**
 * Whether the names of some rows are read by going through the rollup in the
 * order it was written, from their first bucket to their last. Written hour
 * by hour, a period lies together there, and a bucket passed on the way costs
 * a small part of one fetched through an index on its own; a period whose
 * buckets lie far apart keeps the index. Pure.
 *
 * @param int $first   the first bucket's id
 * @param int $last    the last bucket's id
 * @param int $buckets how many buckets the rows have
 * @return bool
 */
function pg_visitors_content_in_order($first, $last, $buckets)
{
    return ($last - $first + 1) <= ($buckets * 20);
}

/**
 * Content lists with the name each row was recorded under in the window, the
 * last by the alphabet where a page was renamed or an item shown under
 * several. Types whose buckets are read in order share one read.
 *
 * @param array $lists  kind => pg_visitors_content_sums() rows
 * @param array $window pg_visitors_content_window()
 * @return array
 */
function pg_visitors_content_names(array $lists, array $window)
{
    $types = array();

    foreach ($lists as $rows) {
        foreach ($rows as $row) {
            if (!isset($row['buckets'])) {
                continue;
            }

            $type = (string) $row['item_type'];
            list($first, $last, $buckets) = $row['buckets'];

            if (!isset($types[$type])) {
                $types[$type] = array('numbers' => array(), 'first' => $first, 'last' => $last, 'buckets' => 0);
            }

            $types[$type]['numbers'][] = (int) (($type === '') ? $row['page_id'] : $row['item_id']);
            $types[$type]['first'] = min($types[$type]['first'], $first);
            $types[$type]['last'] = max($types[$type]['last'], $last);
            $types[$type]['buckets'] += $buckets;
        }
    }

    // A type lying inside the stretch gone through for another one is met on
    // the way, however few its buckets are.
    $first = null;
    $last = null;

    foreach ($types as $part) {
        if (pg_visitors_content_in_order($part['first'], $part['last'], $part['buckets'])) {
            $first = ($first === null) ? $part['first'] : min($first, $part['first']);
            $last = ($last === null) ? $part['last'] : max($last, $part['last']);
        }
    }

    $reads = array();
    $in_order = array();

    foreach ($types as $type => $part) {
        if (($first !== null) && ($part['first'] >= $first) && ($part['last'] <= $last)) {
            $in_order[$type] = $part;
        } else {
            $reads[] = array('types' => array($type => $part), 'in_order' => false);
        }
    }

    if ($in_order) {
        $reads[] = array('types' => $in_order, 'in_order' => true);
    }

    list($dates, $date_values) = pg_visitors_content_dates($window);
    $found = array();

    foreach ($reads as $read) {
        $names = array_map('strval', array_keys($read['types']));
        $cases = '';
        $parts = array();
        $values = array();

        foreach ($names as $place => $type) {
            $numbers = $read['types'][$type]['numbers'];
            $cases .= " WHEN '" . e($type) . "' THEN " . (int) $place;
            $parts[] = "(item_type = ? AND " . (($type === '') ? 'page_id' : 'item_id') . " IN (" . implode(', ', array_fill(0, count($numbers), '?')) . "))";
            $values = array_merge($values, array($type), $numbers);
        }

        $values = array_merge($values, $date_values);

        if ($read['in_order']) {
            $values[] = (int) $first;
            $values[] = (int) $last;
        }

        $result = db_q(
            "SELECT CASE item_type" . $cases . " END AS type_place,
                 CASE WHEN item_type = '' THEN page_id ELSE item_id END AS number,
                 MAX(page_name) AS top_name
             FROM visitor_content_hourly" . ($read['in_order'] ? " USE INDEX (PRIMARY)" : '') . "
             WHERE (" . implode(' OR ', $parts) . ") AND " . $dates . ($read['in_order'] ? " AND id >= ? AND id <= ?" : '') . "
             GROUP BY type_place, number",
            $values
        );

        while ($result && ($row = @mysqli_fetch_assoc($result))) {
            $found[$names[(int) $row['type_place']]][(int) $row['number']] = (string) $row['top_name'];
        }
    }

    foreach ($lists as $kind => $rows) {
        foreach ($rows as $index => $row) {
            if (isset($row['buckets'])) {
                $type = (string) $row['item_type'];
                $number = (int) (($type === '') ? $row['page_id'] : $row['item_id']);
                $lists[$kind][$index]['page_name'] = $found[$type][$number] ?? '';
            }
        }
    }

    return $lists;
}

/**
 * What one content row is, to find it in the other period: the item, else
 * the page id, else the recorded page name. Pure.
 *
 * @param array $row
 * @return string
 */
function pg_visitors_content_key(array $row)
{
    $type = isset($row['item_type']) ? (string) $row['item_type'] : '';
    $id = isset($row['item_id']) ? (int) $row['item_id'] : 0;

    if (($type !== '') && ($id > 0)) {
        return $type . ':' . $id;
    }

    $page_id = isset($row['page_id']) ? (int) $row['page_id'] : 0;

    if ($page_id > 0) {
        return 'page:' . $page_id;
    }

    $name = isset($row['page_name']) ? trim((string) $row['page_name']) : '';

    return 'name:' . (function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name));
}

/**
 * The rows of a content list with the earlier period's views beside each
 * one, cut to the limit. Pure.
 *
 * @param array      $rows        labelled rows now (label, url, views, ...)
 * @param array|null $before_rows the earlier period's rows, null when not compared
 * @param int        $limit
 * @return array list of array('label', 'note', 'url', 'views', 'before' => int|null)
 */
function pg_visitors_content_rows(array $rows, $before_rows, $limit)
{
    $before = null;

    if (is_array($before_rows)) {
        $before = array();

        foreach ($before_rows as $row) {
            $key = pg_visitors_content_key($row);
            $before[$key] = (isset($before[$key]) ? $before[$key] : 0) + (int) $row['views'];
        }
    }

    $out = array();

    foreach ($rows as $row) {
        $key = pg_visitors_content_key($row);

        $out[] = array(
            'label'  => isset($row['label']) ? (string) $row['label'] : '',
            'note'   => isset($row['form_name']) ? (string) $row['form_name'] : '',
            'url'    => isset($row['url']) ? (string) $row['url'] : '',
            'views'  => (int) $row['views'],
            'before' => is_array($before) ? (isset($before[$key]) ? $before[$key] : 0) : null,
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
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
 * A linked name cell: the text, a link to the address when there is one,
 * and a quieter second line (a record's form) when there is one.
 *
 * @param string $label
 * @param string $url
 * @param string $note
 * @return array pg_visitors_table() cell
 */
function pg_visitors_content_name_cell($label, $url, $note = '')
{
    $text = '<span class="text-break">' . h($label) . '</span>';

    if ($url !== '') {
        $text = '<a href="' . h($url) . '" target="_blank" rel="noopener">' . $text . '</a>';
    }

    if ((string) $note !== '') {
        $text .= '<span class="pg-visitors-cell-note text-break">' . h($note) . '</span>';
    }

    return array('html' => $text);
}

/**
 * One content list as a small table: the name, views and, when compared,
 * the change (the earlier views on hover). The first rows show; the rest
 * wait behind "Show all".
 *
 * @param string $title
 * @param array  $rows    pg_visitors_content_rows()
 * @param bool   $compare
 * @return string HTML
 */
function pg_visitors_content_table($title, array $rows, $compare)
{
    $headings = array((lang(array('string' => 'Item (of a list)', 'if_known' => true)) ?? lang('Item')), array('label' => lang('Views'), 'end' => true));

    if ($compare) {
        $headings[] = pg_visitors_change_heading();
    }

    $body = array();

    foreach ($rows as $row) {
        $cells = array(
            pg_visitors_content_name_cell($row['label'], $row['url'], isset($row['note']) ? $row['note'] : ''),
            array('html' => h(pg_format_number($row['views'], 0)), 'sort' => $row['views']),
        );

        if ($compare) {
            $cells[] = pg_visitors_change_cell($row['views'], (int) $row['before']);
        }

        $body[] = $cells;
    }

    return pg_visitors_block($title, pg_visitors_table($headings, $body, array(
        'caption'    => $title,
        'limit'      => PG_VISITORS_LIST_ROWS,
        'hide_first' => true,
    )), 'pg-visitors-content-list');
}

/**
 * The landing page table: the page, visits, forms, orders with commerce on
 * and, when compared, the change (the earlier visits on hover).
 *
 * @param array $rows      pg_visitors_content_landing_rows()
 * @param bool  $compare
 * @param bool  $ecommerce
 * @return string HTML
 */
function pg_visitors_content_landing_table(array $rows, $compare, $ecommerce)
{
    $title = lang('Landing pages');
    $headings = array(lang('Page'), array('label' => lang('Visits'), 'end' => true), array('label' => lang('Forms'), 'end' => true));

    if ($ecommerce) {
        $headings[] = array('label' => lang('Orders'), 'end' => true);
    }

    if ($compare) {
        $headings[] = pg_visitors_change_heading();
    }

    $body = array();

    foreach ($rows as $row) {
        $record = isset($row['record']) ? $row['record'] : null;
        $label = $row['home'] ? lang('Homepage') : $row['value'];
        $url = pg_visitors_content_landing_url($row['value']);
        $note = '';

        if (is_array($record)) {
            $label = ($record['title'] !== '') ? $record['title'] : '/' . ltrim($row['value'], '/');
            $url = pg_visitor_record_address_url(pg_visitor_records_base(), $row['value'], $record['reference_code']);
            $note = $record['form_name'];
        } elseif (!$row['home'] && pg_visitor_record_is_address($row['value'])) {
            // A record's address no record answers any more: the address.
            $url = pg_visitor_record_address_url(pg_visitor_records_base(), $row['value']);
        }

        $cells = array(
            pg_visitors_content_name_cell($label, $url, $note),
            array('html' => h(pg_format_number($row['visits'], 0)), 'sort' => $row['visits']),
            array('html' => h(pg_format_number($row['forms'], 0)), 'sort' => $row['forms']),
        );

        if ($ecommerce) {
            $cells[] = array('html' => h(pg_format_number($row['orders'], 0)), 'sort' => $row['orders']);
        }

        if ($compare) {
            $cells[] = pg_visitors_change_cell($row['visits'], (int) $row['before']);
        }

        $body[] = $cells;
    }

    return pg_visitors_block($title, pg_visitors_table($headings, $body, array(
        'caption' => $title,
        'limit'   => PG_VISITORS_LIST_ROWS,
    )), 'pg-visitors-content-list pg-visitors-content-landing');
}

/**
 * The content section.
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

    $compare = !empty($period['compare']);
    $ecommerce = defined('ECOMMERCE') && ECOMMERCE;

    $window = pg_visitors_content_window((int) $period['from_ts'], (int) $period['to_ts']);
    $previous = pg_visitors_content_window((int) $period['previous_from_ts'], (int) $period['previous_to_ts']);

    $lists = '';
    $kinds = pg_visitors_content_kinds($ecommerce);

    // The pages list is read deeper and cut after the pages drawing its
    // records are left out.
    $limits = array_fill_keys(array_keys($kinds), PG_VISITORS_CONTENT_TOP);
    $limits['page'] = PG_VISITORS_CONTENT_TOP + PG_VISITOR_RECORDS_SPARE;
    $read = pg_visitors_content_lists($limits, $window, true, $user);

    foreach ($kinds as $kind => $title) {
        $rows = pg_visitor_label_content_rows($read[$kind]);

        if ($kind === 'page') {
            $rows = pg_visitor_record_rows($rows, PG_VISITORS_CONTENT_TOP);
        }

        // A kind with no view in the period is left out, so a site without
        // a catalog or form items shows no empty tables for them.
        if (!$rows) {
            continue;
        }

        $rows = pg_visitors_content_rows(
            $rows,
            $compare ? pg_visitors_content_read($kind, $previous, PG_VISITORS_CONTENT_DEPTH, false) : null,
            PG_VISITORS_CONTENT_TOP
        );

        $lists .= pg_visitors_content_table($title, $rows, $compare);
    }

    // The breakdown's last moment is counted; the period's to_ts is not.
    $landing = pg_visitor_breakdown('landing_page_name', (int) $period['from_ts'], (int) $period['to_ts'] - 1, PG_VISITORS_CONTENT_DEPTH);
    $landing_before = $compare
        ? pg_visitor_breakdown('landing_page_name', (int) $period['previous_from_ts'], (int) $period['previous_to_ts'] - 1, PG_VISITORS_CONTENT_DEPTH)
        : null;

    $landing_rows = pg_visitors_content_landing_rows(
        is_array($landing) ? $landing['rows'] : array(),
        $compare ? (is_array($landing_before) ? $landing_before['rows'] : array()) : null,
        pg_visitors_content_home_names(),
        ((int) $user['role'] < 3) ? PG_VISITORS_CONTENT_TOP : PG_VISITORS_CONTENT_DEPTH
    );

    $landing_rows = pg_visitors_content_landing_records($landing_rows, $window, $user, PG_VISITORS_CONTENT_TOP);

    if (($lists === '') && !$landing_rows) {
        return pg_visitors_section('content', lang('Content'), pg_visitors_empty());
    }

    // The landing pages under the lists, not in their grid: a list alone
    // then takes the whole width.
    $body = (($lists !== '') ? '<div class="pg-visitors-content-lists">' . $lists . '</div>' : '')
        . pg_visitors_content_landing_table($landing_rows, $compare, $ecommerce);

    return pg_visitors_section('content', lang('Content'), $body);
}
