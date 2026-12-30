<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Records (blog posts, collection records) in the visitor page lists: a
 * record's row is named by its title as the record page prints it, with its
 * form's name as a second line, and linked to the record's own address.
 * The lists that rank views (the Visitors screen's most viewed pages, the
 * dashboard's most visited, GET /reports/top-content) leave out the row of
 * the page that draws the records while its records are listed. The lists
 * keyed by address (landing pages, pages and Google, GET /reports/pages)
 * find the record of a key through the views the content rollup counted on
 * that name (pg_visitor_record_landing_name()). A record deleted since
 * keeps its address for a name. Loaded by its callers, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');

/**
 * How many rows more than shown a ranked list is read, so the rows left
 * out (drawing pages) do not shorten it.
 */
const PG_VISITOR_RECORDS_SPARE = 20;

/**
 * How many items of a window, the most viewed first, are judged for a
 * person who is not told every record by name.
 */
const PG_VISITOR_RECORDS_JUDGED = 5000;

/**
 * A record's title as its record page prints it: the values of the form's
 * title fields in their order, rich text as plain text, joined by a space.
 * Pure but for convert_html_to_text() on a rich text value.
 *
 * @param array $values list of array('data', 'type') in field order
 * @return string
 */
function pg_visitor_record_title(array $values)
{
    $parts = array();

    foreach ($values as $value) {
        $data = isset($value['data']) ? (string) $value['data'] : '';

        if ((isset($value['type']) && ($value['type'] === 'html')) && ($data !== '')) {
            $data = function_exists('convert_html_to_text') ? convert_html_to_text($data) : strip_tags($data);
        }

        $data = trim(preg_replace('/\s+/u', ' ', $data));

        if ($data !== '') {
            $parts[] = $data;
        }
    }

    return implode(' ', $parts);
}

/**
 * Whether a page key (pg_visitor_page_key()) or a recorded name is a
 * record's own address: a path under a page (blog/my-post) or a reference
 * code (blog-post?r=ab12). A page's own name has neither. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_visitor_record_is_address($name)
{
    $name = trim((string) $name, " /\t\n\r");

    return ($name !== '') && ((strpos($name, '/') !== false) || (strpos($name, '?r=') !== false));
}

/**
 * The address of a recorded name on the site: the path encoded, the
 * reference code kept as the query. Pure.
 *
 * @param string $base the site's address, ending in '/'
 * @param string $name a recorded name or a page key
 * @param string $code the record's reference code as stored, '' to keep the name's
 * @return string
 */
function pg_visitor_record_address_url($base, $name, $code = '')
{
    $name = ltrim((string) $name, '/');
    $query = '';
    $mark = strpos($name, '?');

    if ($mark !== false) {
        parse_str(substr($name, $mark + 1), $values);
        $name = substr($name, 0, $mark);
        $kept = (isset($values['r']) && is_scalar($values['r'])) ? trim((string) $values['r']) : '';

        if ((string) $code !== '') {
            $kept = (string) $code;
        }

        if ($kept !== '') {
            $query = '?r=' . rawurlencode($kept);
        }
    }

    return (string) $base . encode_url_path(trim($name, '/')) . $query;
}

/**
 * The record ids the content rollup counted views of under each name: a
 * name that is a record's address and names one record only. Pure.
 *
 * @param array $rows       array('page_name', 'item_type', 'item_id') rows
 * @param array $home_names the names of the pages marked as home
 * @return array page key => record id
 */
function pg_visitor_record_key_map(array $rows, array $home_names)
{
    $found = array();

    foreach ($rows as $row) {
        if (((string) ($row['item_type'] ?? '') !== 'form') || ((int) ($row['item_id'] ?? 0) <= 0)) {
            continue;
        }

        $key = pg_visitor_page_key((string) $row['page_name'], $home_names);

        if (!pg_visitor_record_is_address($key)) {
            continue;
        }

        $found[$key][(int) $row['item_id']] = true;
    }

    $map = array();

    foreach ($found as $key => $ids) {
        if (count($ids) === 1) {
            $map[(string) $key] = (int) key($ids);
        }
    }

    return $map;
}

/**
 * The rows of a ranked list without the page that draws records while one
 * of its records is listed: a page row (no item) whose page id a record row
 * was counted on. A home page keeps its row: it is the site's front as
 * well. With a limit, only the records among the first $limit rows kept
 * count, and the answer is cut to $limit: a list read deeper than it shows
 * keeps the drawing page of a record that waits below the cut. Pure.
 *
 * @param array $rows     content rows (page_id, item_type, item_id), in rank order
 * @param array $home_ids the ids of the pages marked as home
 * @param int   $limit    the rows shown, 0 for every row
 * @return array the rows kept, in order, as a list
 */
function pg_visitor_record_drop_drawing(array $rows, array $home_ids, $limit = 0)
{
    $rows = array_values($rows);
    $limit = max(0, (int) $limit);
    $home = array();

    foreach ($home_ids as $id) {
        $home[(int) $id] = true;
    }

    $keep = function (array $drawing) use ($rows) {
        $out = array();

        foreach ($rows as $row) {
            $page_row = ((string) ($row['item_type'] ?? '') === '');

            if ($page_row && isset($drawing[(int) ($row['page_id'] ?? 0)])) {
                continue;
            }

            $out[] = $row;
        }

        return $out;
    };

    // Leaving a page out moves the rows below it up, so a record that came
    // into the shown rows may leave its own page out in turn: repeated until
    // no new page leaves. Shown records stay shown, so this ends.
    $drawing = array();

    while (true) {
        $out = $keep($drawing);
        $added = false;

        foreach (($limit > 0) ? array_slice($out, 0, $limit) : $out as $row) {
            $page = (int) ($row['page_id'] ?? 0);

            if (((string) ($row['item_type'] ?? '') === 'form') && ((int) ($row['item_id'] ?? 0) > 0) && ($page > 0) && !isset($home[$page]) && !isset($drawing[$page])) {
                $drawing[$page] = true;
                $added = true;
            }
        }

        if (!$added) {
            return ($limit > 0) ? array_slice($out, 0, $limit) : $out;
        }
    }
}

/**
 * One row per record: a ranked read that groups by recorded name as well
 * (pg_visitor_top_content()) gives one record as several rows, since each
 * hourly bucket keeps the name of its first view (the drawing page's name
 * before visits landed on the record, its pretty address, its ?r= address).
 * Their views are added up on the row of the record's own address with the
 * most views (else the row with the most views), and the rows are ranked
 * again by views, ties in their order. Pure.
 *
 * @param array $rows content rows (page_name, item_type, item_id, views), in rank order
 * @return array
 */
function pg_visitor_record_merge_rows(array $rows)
{
    $out = array();
    $at = array();
    $best = array();

    foreach (array_values($rows) as $row) {
        $id = (((string) ($row['item_type'] ?? '') === 'form') && ((int) ($row['item_id'] ?? 0) > 0)) ? (int) $row['item_id'] : 0;

        if ($id === 0) {
            $out[] = $row;
            continue;
        }

        $views = (int) ($row['views'] ?? 0);
        $rank = array(pg_visitor_record_is_address((string) ($row['page_name'] ?? '')) ? 1 : 0, $views);

        if (!isset($at[$id])) {
            $at[$id] = count($out);
            $best[$id] = $rank;
            $row['views'] = $views;
            $out[] = $row;
            continue;
        }

        $total = (int) $out[$at[$id]]['views'] + $views;

        if ($rank > $best[$id]) {
            $best[$id] = $rank;
            $out[$at[$id]] = $row;
        }

        $out[$at[$id]]['views'] = $total;
    }

    $order = array_keys($out);

    usort($order, function ($a, $b) use ($out) {
        $va = (int) ($out[$a]['views'] ?? 0);
        $vb = (int) ($out[$b]['views'] ?? 0);

        if ($va !== $vb) {
            return ($va > $vb) ? -1 : 1;
        }

        return $a - $b;
    });

    $ranked = array();

    foreach ($order as $index) {
        $ranked[] = $out[$index];
    }

    return $ranked;
}

/**
 * Record fields on labelled content rows: a record row is named by its
 * title (its address-name label kept when it has none) and linked to the
 * address its views were counted under when that is the record's own;
 * title, record_id and form_name are added to every row (null and '' on
 * the others). A record not in $records was deleted: its row is named by
 * its address. Pure.
 *
 * @param array  $rows    pg_visitor_label_content_rows() rows
 * @param array  $records pg_visitor_records_read()
 * @param string $base    the site's address, ending in '/'
 * @return array
 */
function pg_visitor_record_apply(array $rows, array $records, $base)
{
    foreach ($rows as $index => $row) {
        $rows[$index]['title'] = null;
        $rows[$index]['record_id'] = null;
        $rows[$index]['form_name'] = '';

        if (((string) ($row['item_type'] ?? '') !== 'form') || ((int) ($row['item_id'] ?? 0) <= 0)) {
            continue;
        }

        $id = (int) $row['item_id'];
        $name = trim((string) ($row['page_name'] ?? ''));
        $rows[$index]['record_id'] = $id;

        if (!isset($records[$id])) {
            $rows[$index]['label'] = '/' . ltrim($name, '/');
            $rows[$index]['url'] = pg_visitor_record_address_url($base, $name);
            continue;
        }

        $record = $records[$id];

        if ($record['title'] !== '') {
            $rows[$index]['label'] = $record['title'];
            $rows[$index]['title'] = $record['title'];
        }

        $rows[$index]['form_name'] = $record['form_name'];

        if (pg_visitor_record_is_address($name)) {
            $rows[$index]['url'] = pg_visitor_record_address_url($base, $name, $record['reference_code']);
        }
    }

    return $rows;
}

/**
 * The records of the ids, read once: title, form name and reference code.
 *
 * @param array $ids record (forms) ids
 * @return array id => array('title', 'form_name', 'reference_code')
 */
function pg_visitor_records_read(array $ids)
{
    $list = array();

    foreach ($ids as $id) {
        if ((int) $id > 0) {
            $list[(int) $id] = (int) $id;
        }
    }

    if (!$list) {
        return array();
    }

    // One row per title field of each record, in field order; a record
    // without a title field comes once with no value.
    $rows = db_items(
        "SELECT
            forms.id,
            forms.reference_code,
            custom_form_pages.form_name,
            form_data.data,
            form_data.type
        FROM forms
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        LEFT JOIN form_fields ON form_fields.page_id = forms.page_id AND form_fields.rss_field = 'title'
        LEFT JOIN form_data ON form_data.form_id = forms.id AND form_data.form_field_id = form_fields.id
        WHERE forms.id IN (" . implode(',', $list) . ")
        ORDER BY forms.id, form_fields.sort_order");

    $values = array();
    $records = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $id = (int) $row['id'];

        if (!isset($records[$id])) {
            $records[$id] = array(
                'title'          => '',
                'form_name'      => trim((string) $row['form_name']),
                'reference_code' => trim((string) $row['reference_code']),
            );
            $values[$id] = array();
        }

        if ($row['data'] !== null) {
            $values[$id][] = array('data' => (string) $row['data'], 'type' => (string) $row['type']);
        }
    }

    foreach ($values as $id => $list) {
        $records[$id]['title'] = pg_visitor_record_title($list);
    }

    return $records;
}

/**
 * The site's address, ending in '/'.
 *
 * @return string
 */
function pg_visitor_records_base()
{
    return (defined('URL_SCHEME') ? URL_SCHEME : '')
        . (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
        . (defined('PATH') ? PATH : '/');
}

/**
 * The ids of the pages marked as home.
 *
 * @return array
 */
function pg_visitor_records_home_ids()
{
    $ids = array();

    foreach ((array) db_items("SELECT page_id FROM page WHERE page_home = 'yes'") as $row) {
        $ids[] = (int) $row['page_id'];
    }

    return $ids;
}

/**
 * A ranked list of labelled content rows with its records named and the
 * drawing pages left out, cut to the limit.
 *
 * @param array $rows  pg_visitor_label_content_rows() rows in rank order
 * @param int   $limit
 * @return array
 */
function pg_visitor_record_rows(array $rows, $limit)
{
    $rows = pg_visitor_record_merge_rows($rows);
    $limit = max(1, (int) $limit);
    $drawing = false;

    foreach ($rows as $row) {
        if (((string) ($row['item_type'] ?? '') === 'form') && ((int) ($row['item_id'] ?? 0) > 0)) {
            $drawing = true;
            break;
        }
    }

    $rows = $drawing
        ? pg_visitor_record_drop_drawing($rows, pg_visitor_records_home_ids(), $limit)
        : array_slice(array_values($rows), 0, $limit);

    // Only the records shown are read.
    $ids = array();

    foreach ($rows as $row) {
        if (((string) ($row['item_type'] ?? '') === 'form') && ((int) ($row['item_id'] ?? 0) > 0)) {
            $ids[] = (int) $row['item_id'];
        }
    }

    $rows = pg_visitor_record_apply($rows, pg_visitor_records_read($ids), pg_visitor_records_base());

    return $rows;
}

/**
 * The condition on visitor_content_hourly that keeps the pages and the items
 * a person is told by name (pg_content_named_lists()), '' for a person who is
 * told all of them. Asked once for all the lists of a screen, over the days
 * from the earliest to the latest of them; an item that was not judged is
 * left out.
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @param array  $user  id, role, manage_ecommerce
 * @return string SQL that begins with AND
 */
function pg_visitor_records_told_sql($first, $last, $user)
{
    if ((int) $user['role'] < 3) {
        return '';
    }

    $rows = array();

    if (function_exists('pg_visitor_rollup_ready') && pg_visitor_rollup_ready()) {
        $rows = db_items(
            "SELECT item_type, item_id
             FROM visitor_content_hourly
             WHERE stat_date >= '" . e($first) . "' AND stat_date <= '" . e($last) . "' AND item_type <> '' AND item_id > 0
             GROUP BY item_type, item_id
             ORDER BY SUM(views) DESC, item_type, item_id
             LIMIT " . PG_VISITOR_RECORDS_JUDGED);
    }

    $told = array();

    if (is_array($rows) && $rows) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

        foreach (pg_content_named_lists(array('items' => $rows), $user)['items'] as $row) {
            $told[(string) $row['item_type']][] = (int) $row['item_id'];
        }
    }

    $sql = "item_type = ''";

    foreach ($told as $type => $ids) {
        $sql .= " OR (item_type = '" . e($type) . "' AND item_id IN (" . implode(',', $ids) . "))";
    }

    return ' AND (' . $sql . ')';
}

/**
 * The most viewed content of a window (pg_visitor_top_content()) with its
 * records named and the drawing pages left out.
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @param int    $limit
 * @param string $told  pg_visitor_records_told_sql() of the person who reads
 * @return array
 */
function pg_visitor_record_top_content($first, $last, $limit, $told)
{
    $limit = max(1, (int) $limit);

    return pg_visitor_record_rows(pg_visitor_top_content($first, $last, $limit + PG_VISITOR_RECORDS_SPARE, $told), $limit);
}

/**
 * The record addresses of a list a user (role 3) is told: those of a record
 * they are told by name (pg_content_named_lists()). An address no known
 * record answers is told only where a page has that name.
 *
 * @param array $keys  index => page key of a record address
 * @param array $names index => the name each was recorded under
 * @param array $map   pg_visitor_record_key_map()
 * @param array $user  id, role, manage_ecommerce
 * @return array index => page key, those told
 */
function pg_visitor_record_keys_told(array $keys, array $names, array $map, $user)
{
    if (((int) $user['role'] < 3) || !$keys) {
        return $keys;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

    $records = array();
    $unknown = array();

    foreach ($keys as $index => $key) {
        if (isset($map[$key])) {
            $records[] = array('item_type' => 'form', 'item_id' => (int) $map[$key]);
        } else {
            $unknown[$index] = pg_visitor_record_lower((string) $names[$index]);
        }
    }

    $told = array_flip(array_column(pg_content_named_lists(array('records' => $records), $user)['records'], 'item_id'));
    $pages = array();

    if ($unknown) {
        foreach ((array) db_values("SELECT page_name FROM page WHERE page_name IN ('" . implode("', '", array_map('e', array_unique($unknown))) . "')") as $name) {
            $pages[pg_visitor_record_lower((string) $name)] = true;
        }
    }

    return array_filter($keys, function ($key, $index) use ($map, $told, $unknown, $pages) {
        return isset($unknown[$index]) ? isset($pages[$unknown[$index]]) : isset($told[(int) $map[$key]]);
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * A recorded name as names are compared: trimmed, in small letters. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_visitor_record_lower($name)
{
    $name = trim((string) $name);

    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

/**
 * The record rows of the content rollup in a window, to find the record of
 * an address key: the most viewed first, so the limit keeps the addresses
 * a ranked list shows.
 *
 * @param string $first     Y-m-d
 * @param string $last      Y-m-d
 * @param int    $last_hour the last hour of the last day counted, 23 for the whole day
 * @return array list of array('page_name', 'item_type', 'item_id')
 */
function pg_visitor_record_views_read($first, $last, $last_hour = 23)
{
    if (!function_exists('pg_visitor_rollup_ready') || !pg_visitor_rollup_ready()) {
        return array();
    }

    $result = db_q(
        "SELECT page_name, item_type, item_id
         FROM visitor_content_hourly
         WHERE item_type = 'form' AND item_id > 0
           AND stat_date >= ?
           AND (stat_date < ? OR (stat_date = ? AND stat_hour <= ?))
         GROUP BY page_name, item_type, item_id
         ORDER BY SUM(views) DESC
         LIMIT 5000",
        array((string) $first, (string) $last, (string) $last, (int) $last_hour)
    );

    $rows = array();

    while ($result && ($row = @mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * The records of address keys: key => array('record_id', 'title',
 * 'form_name', 'reference_code'); a key whose record was deleted, or that
 * no record view names, is not in the answer.
 *
 * @param array $keys page keys
 * @param array $map  pg_visitor_record_key_map()
 * @return array
 */
function pg_visitor_record_keys(array $keys, array $map)
{
    $ids = array();

    foreach ($keys as $key) {
        if (isset($map[(string) $key])) {
            $ids[] = $map[(string) $key];
        }
    }

    $records = pg_visitor_records_read($ids);
    $out = array();

    foreach ($keys as $key) {
        $id = isset($map[(string) $key]) ? $map[(string) $key] : 0;

        if ($id && isset($records[$id])) {
            $out[(string) $key] = array('record_id' => $id) + $records[$id];
        }
    }

    return $out;
}
