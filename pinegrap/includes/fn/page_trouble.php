<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where visitors get stuck (2026.11.0): three counts beside the clicks of
 * includes/fn/page_clicks.php, a page and an element a day, in the same day
 * rollup page_click_daily:
 *
 *   • rage: several clicks on one element within a second,
 *   • dead: a click on something that is no link, button or field and that
 *     changed nothing,
 *   • left: a form left after a field was filled; the field's name, never
 *     its value.
 *
 * The page's script (assets/js/pg_clicks.src.js) sends them as the part "ct"
 * of the clicks' request, or alone when a form was left after the clicks had
 * been sent. page_clicks.php asks its own gate first (the switch, a refusal
 * of statistics, crawlers, who is signed in, the rate limit, the page's
 * signature), so whatever is not counted there is not counted here. An
 * element is named by the same four parts, folded alike; no cookie, no
 * identifier, nothing about the visitor is kept, and the rows go with the
 * clicks' after PG_PAGE_CLICKS_DAYS.
 *
 * Not in the general load: page_view.php, the Visitors section, the report
 * route and the designer's read load it. Needs page_clicks.php.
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
 * Different elements a page keeps rows for in a day, the three kinds and
 * the three devices together, beside the clicks' PG_PAGE_CLICKS_ELEMENTS. A
 * further one is not counted; one that has its row keeps counting.
 */
define('PG_PAGE_TROUBLE_ELEMENTS', 100);

/**
 * The same for one record of a page, beside the clicks'
 * PG_PAGE_CLICKS_RECORD_ELEMENTS.
 */
define('PG_PAGE_TROUBLE_RECORD_ELEMENTS', 20);

/**
 * The kinds of row, by the list of the beacon each comes in.
 *
 * @return array
 */
function pg_page_trouble_kinds()
{
    return array('r' => 'rage', 'x' => 'dead', 'f' => 'left');
}

/**
 * What an element can be in a kind's rows: a link or a button, a picture, a
 * heading or a text, and for a form left its field. A dead click on a link or
 * button is one that something lying over it took. Pure.
 *
 * @param string $kind
 * @return array
 */
function pg_page_trouble_roles($kind)
{
    return ($kind === 'left') ? array('field') : array('link', 'button', 'image', 'title', 'text');
}

/**
 * True when page_click_daily takes the three kinds (11.0.448).
 *
 * @return bool
 */
function pg_page_trouble_ready()
{
    return pg_page_clicks_ready() && (strpos(pg_schema_column_type('page_click_daily', 'kind'), "'rage'") !== false);
}

/**
 * Whether the script may send the words of a heading or a text of this page.
 * A cart, a checkout page or a receipt can say a person's name or address in
 * them, so a page of which any part was drawn for this visitor gives none:
 * its headings and texts count by their page part alone. A question of a
 * form, a calendar's month or a language tell nothing of a person. Pure.
 *
 * @param string $page_type
 * @param array  $personal  pg_page_cache_personal_reasons()
 * @return bool
 */
function pg_page_trouble_words($page_type, array $personal)
{
    $of_nobody = array('captcha', 'calendar', 'calendar_back', 'language_redirect', 'market_link', 'page_no_design');

    return !array_diff($personal, $of_nobody) && !in_array((string) $page_type, array(
        'shopping cart', 'express order', 'order form', 'shipping address and arrival', 'shipping method',
        'billing information', 'order preview', 'order receipt', 'view order', 'custom form confirmation',
        'membership confirmation', 'registration confirmation', 'affiliate sign up confirmation', 'affiliate welcome',
        'my account', 'my account profile', 'update address book', 'email preferences'), true);
}

/**
 * The beacon's part read back: the device ('d') and the lists 'r' (rage), 'x'
 * (dead) and 'f' (forms left), each element four parts as a click's. Every
 * address and label is folded again; an element counts once a kind; one with
 * nothing left to name it is dropped, but a heading or a text, which then
 * counts by its page part. Null when anything is out of shape. Pure.
 *
 * @param mixed  $raw
 * @param string $site_host
 * @return array|null device, rows (list of kind, area, role, url, label)
 */
function pg_page_trouble_parse($raw, $site_host = '')
{
    if (!is_string($raw) || (strlen($raw) > 8192)) {
        return null;
    }

    $data = json_decode($raw, true);

    if (!is_array($data) || !isset($data['d']) || !in_array($data['d'], array('desktop', 'mobile', 'tablet'), true)) {
        return null;
    }

    $rows = array();
    $sent = 0;

    foreach (pg_page_trouble_kinds() as $key => $kind) {
        $list = isset($data[$key]) ? $data[$key] : array();

        if (!is_array($list) || (array_values($list) !== $list)) {
            return null;
        }

        $sent += count($list);

        if ($sent > PG_PAGE_CLICKS_BEACON) {
            return null;
        }

        foreach ($list as $element) {
            if (!is_array($element) || (count($element) !== 4) || (array_values($element) !== $element)) {
                return null;
            }

            list($area, $role, $url, $label) = $element;

            if (!in_array($area, pg_page_clicks_areas(), true) || !in_array($role, pg_page_trouble_roles($kind), true)
                || !is_string($url) || (strlen($url) > 2048) || !is_string($label) || (strlen($label) > 1024)) {
                return null;
            }

            $row = array($kind, $area, $role, pg_page_clicks_fold_url($url, $site_host), pg_page_clicks_fold_label($label));

            if (($row[3] === '') && ($row[4] === '') && ($role !== 'title') && ($role !== 'text')) {
                continue;
            }

            $rows[implode("\n", $row)] = $row;
        }
    }

    return array('device' => $data['d'], 'rows' => array_values($rows));
}

/**
 * The rows of the rollup one part raises. Pure.
 *
 * @param string $day
 * @param int    $page_id
 * @param array  $part pg_page_trouble_parse()
 * @return array of pg_page_clicks_row()
 */
function pg_page_trouble_rows($day, $page_id, array $part, array $item = array())
{
    $rows = array();

    foreach ($part['rows'] as $row) {
        $rows[] = pg_page_clicks_row($day, $page_id, $part['device'], $row[0], 0, $row[1], $row[2], $row[3], $row[4], $item);
    }

    return $rows;
}

/**
 * Counts the part into the site day: a row per element and kind for the
 * page, and beside it for the record the page shows, each within its own
 * bound. Nothing before the step has run.
 *
 * @param int    $page_id   a page this site signed
 * @param mixed  $raw       the part as it came
 * @param string $site_host
 * @param array  $item      the record this site signed with it
 * @return int the page's rows raised
 */
function pg_page_trouble_record($page_id, $raw, $site_host, array $item = array())
{
    $part = pg_page_trouble_parse($raw, $site_host);
    $page_id = (int) $page_id;

    if (($part === null) || !$part['rows'] || ($page_id <= 0) || !pg_page_trouble_ready()) {
        return 0;
    }

    $day = date('Y-m-d');
    $item = pg_page_clicks_item($item);
    $raised = pg_page_trouble_count($day, $page_id, $part);

    if (($item['id'] > 0) && pg_page_clicks_records_ready()) {
        pg_page_trouble_count($day, $page_id, $part, $item);
    }

    return $raised;
}

/**
 * Raises the rows of one part for the page or for one record of it: a known
 * element counts on, a new one only within the bound.
 *
 * @param string $day
 * @param int    $page_id
 * @param array  $part pg_page_trouble_parse()
 * @param array  $item none: the page's own rows
 * @return int rows raised
 */
function pg_page_trouble_count($day, $page_id, array $part, array $item = array())
{
    $record = !empty($item['id']);
    $bound = $record ? PG_PAGE_TROUBLE_RECORD_ELEMENTS : PG_PAGE_TROUBLE_ELEMENTS;
    $counted = (int) db_value("SELECT COUNT(*) FROM page_click_daily WHERE page_id = " . (int) $page_id
        . " AND day = '" . $day . "' AND kind IN ('rage', 'dead', 'left')"
        . ($record ? " AND item_type = '" . e($item['type']) . "' AND item_id = " . (int) $item['id'] : pg_page_clicks_own_sql()));
    $raised = 0;

    if ($record && ($counted < $bound) && !pg_page_clicks_records_room($day, $page_id)) {
        $counted = $bound;
    }

    foreach (pg_page_trouble_rows($day, $page_id, $part, $item) as $row) {
        if ($counted >= $bound) {
            $raised += pg_page_clicks_raise_known($row) ? 1 : 0;

            continue;
        }

        $result = pg_page_clicks_raise($row);
        $counted += ($result === 1) ? 1 : 0;
        $raised += ($result > 0) ? 1 : 0;
    }

    return $raised;
}

/**
 * The sums a page and kind of read rows, a kind that was not counted as 0.
 * Pure.
 *
 * @param array $rows each page_id, kind, hits
 * @return array page id => array(rage, dead, left)
 */
function pg_page_trouble_by_page(array $rows)
{
    $pages = array();

    foreach ($rows as $row) {
        if (!in_array($row['kind'], pg_page_trouble_kinds(), true)) {
            continue;
        }

        $page_id = (int) $row['page_id'];

        if (!isset($pages[$page_id])) {
            $pages[$page_id] = array('rage' => 0, 'dead' => 0, 'left' => 0);
        }

        $pages[$page_id][$row['kind']] += (int) $row['hits'];
    }

    return $pages;
}

/**
 * How often each kind was counted on these pages in a period, one read for
 * all of them.
 *
 * @param array  $page_ids
 * @param string $from   Y-m-d
 * @param string $to     Y-m-d
 * @param string $device
 * @return array page id => array(rage, dead, left); a page without any is
 *               left out
 */
function pg_page_trouble_pages(array $page_ids, $from, $to, $device = '')
{
    $where = pg_page_clicks_where_sql($from, $to, $device);
    $page_ids = array_filter(array_map('intval', $page_ids));

    if (($where === '') || !$page_ids || !pg_page_trouble_ready()) {
        return array();
    }

    $rows = db_items("SELECT page_id, kind, SUM(hits) AS hits FROM page_click_daily WHERE kind IN ('rage', 'dead', 'left') AND "
        . $where . pg_page_clicks_own_sql() . " AND page_id IN (" . implode(',', $page_ids) . ") GROUP BY page_id, kind");

    return pg_page_trouble_by_page(is_array($rows) ? $rows : array());
}

/**
 * The form_fields row a field's name says, as a system layout writes it
 * (get_form_info()): "440" on a custom form, "field_12" on a billing or
 * shipping form, "shipping_3_field_12" for one of several recipients, "[]"
 * after it where several values may be picked. Pure.
 *
 * @param string $label page_click_daily.label
 * @return int 0 when it says none
 */
function pg_page_trouble_field_id($label)
{
    return preg_match('/^(?:(?:shipping_[0-9]+_)?field_)?([0-9]{1,9})(?:\[\])?$/D', (string) $label, $match) ? (int) $match[1] : 0;
}

/**
 * The fields the forms left of a page name by their number, one read for all
 * rows. Only the page's own fields are answered: the number came from a
 * browser and tells nothing of another page.
 *
 * @param int   $page_id
 * @param array $rows    each kind, label
 * @return array field id => array(label, name)
 */
function pg_page_trouble_field_labels($page_id, array $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $id = ($row['kind'] === 'left') ? pg_page_trouble_field_id($row['label']) : 0;

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $found = db_items("SELECT id, label, name FROM form_fields WHERE page_id = " . (int) $page_id . " AND id IN (" . implode(',', $ids) . ")");
    $fields = array();

    foreach (is_array($found) ? $found : array() as $field) {
        $fields[(int) $field['id']] = array('label' => $field['label'], 'name' => $field['name']);
    }

    return $fields;
}

/**
 * The rows with each form left named by its field's label where it was
 * counted by the field's number. One field counted by both is one row with
 * their sum, a closing colon or star aside; most counted first. Pure.
 *
 * @param array $rows   each kind, area, role, url, label, views (int)
 * @param array $fields pg_page_trouble_field_labels()
 * @return array
 */
function pg_page_trouble_name_fields(array $rows, array $fields)
{
    if (!$fields) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

    $out = array();

    foreach ($rows as $row) {
        $label = (string) $row['label'];

        if ($row['kind'] === 'left') {
            $id = pg_page_trouble_field_id($label);

            if (isset($fields[$id])) {
                $row['label'] = ws_change_answer_label($fields[$id]['label'], $fields[$id]['name']);
            }

            $label = rtrim($row['label'], ' :*');
        }

        $place = implode("\n", array($row['kind'], $row['area'], $row['role'], $row['url'], $label));

        if (isset($out[$place])) {
            $out[$place]['views'] += $row['views'];
        } else {
            $out[$place] = $row + array('place' => count($out));
        }
    }

    // usort() keeps the order of equal rows only from PHP 8 on.
    usort($out, function ($a, $b) {
        return ($b['views'] - $a['views']) ?: ($a['place'] - $b['place']);
    });

    foreach ($out as $i => $row) {
        unset($out[$i]['place']);
    }

    return $out;
}

/**
 * One page's elements visitors got stuck at in a period, most counted first:
 * the page views it was counted in and their share of all the page's views.
 * A form left is named by its field's label, also where a system layout sent
 * the field's number.
 *
 * @param int    $page_id
 * @param string $from   Y-m-d
 * @param string $to     Y-m-d
 * @param string $device
 * @param int    $views  pg_page_clicks_page() views
 * @param int    $limit
 * @param array  $item   type and id of a record, empty for the page
 * @return array each kind, area, role, url, label, views, share
 */
function pg_page_trouble_page($page_id, $from, $to, $device, $views, $limit = PG_PAGE_TROUBLE_ELEMENTS, array $item = array())
{
    $where = pg_page_clicks_where_sql($from, $to, $device);

    if (($where === '') || ((int) $page_id <= 0) || !pg_page_trouble_ready()) {
        return array();
    }

    // Rows of one field may be joined below, so more than a small limit is read.
    $limit = max(1, (int) $limit);
    $rows = db_items("SELECT kind, area, role, url, label, SUM(hits) AS views FROM page_click_daily"
        . " WHERE page_id = " . (int) $page_id . " AND kind IN ('rage', 'dead', 'left') AND " . $where . ($item ? pg_page_clicks_item_sql($item) : pg_page_clicks_own_sql())
        . " GROUP BY kind, area, role, url, label ORDER BY views DESC, kind, area, role, url, label LIMIT " . max(PG_PAGE_TROUBLE_ELEMENTS, $limit));
    $rows = is_array($rows) ? $rows : array();

    foreach ($rows as $i => $row) {
        $rows[$i]['views'] = (int) $row['views'];
    }

    $rows = array_slice(pg_page_trouble_name_fields($rows, pg_page_trouble_field_labels($page_id, $rows)), 0, $limit);

    foreach ($rows as $i => $row) {
        $rows[$i]['share'] = pg_page_clicks_share($row['views'], $views);
    }

    return $rows;
}
