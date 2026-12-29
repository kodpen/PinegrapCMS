<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The writing half of the click and scroll counter (page_clicks.php): the
 * rows one beacon raises in page_click_daily, for the page and beside it for
 * the record the page shows, and the bounds of new rows a day.
 *
 * Not in the general load: pg_page_clicks_beacon() loads it once a beacon
 * may count. Needs page_clicks.php.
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
 * Different elements a record keeps rows for in a day (the three devices
 * together); clicks on further ones count in the record's "other" row.
 */
define('PG_PAGE_CLICKS_RECORD_ELEMENTS', 40);

/**
 * Rows a page and its records may have in a day before no record of it is
 * given a new element row: further clicks count in the record's "other" row.
 */
define('PG_PAGE_CLICKS_RECORDS_ROWS', 20000);

/**
 * The row key: sha1 of its parts as they are kept, one per line (a folded
 * address or label holds no line break). Pure.
 *
 * @return string 40 hex characters
 */
function pg_page_clicks_key($day, $page_id, $device, $kind, $depth, $area, $role, $url, $label, array $item = array())
{
    $parts = array((string) $day, (int) $page_id, (string) $device, (string) $kind, (int) $depth,
        (string) $area, (string) $role, (string) $url, (string) $label);
    $item = pg_page_clicks_item($item);

    // A page's own row keeps the key it had before records were counted.
    if ($item['id'] > 0) {
        $parts[] = $item['type'];
        $parts[] = $item['id'];
    }

    return sha1(implode("\n", $parts));
}

/**
 * One row of the rollup with its key. Pure.
 *
 * @return array id, day, page_id, device, kind, depth, area, role, url,
 *               label, item_type, item_id
 */
function pg_page_clicks_row($day, $page_id, $device, $kind, $depth = 0, $area = '', $role = '', $url = '', $label = '', array $item = array())
{
    $item = pg_page_clicks_item($item);

    return array(
        'id' => pg_page_clicks_key($day, $page_id, $device, $kind, $depth, $area, $role, $url, $label, $item),
        'day' => (string) $day,
        'page_id' => (int) $page_id,
        'device' => (string) $device,
        'kind' => (string) $kind,
        'depth' => (int) $depth,
        'area' => (string) $area,
        'role' => (string) $role,
        'url' => (string) $url,
        'label' => (string) $label,
        'item_type' => $item['type'],
        'item_id' => $item['id'],
    );
}

/**
 * The rows one beacon raises: its views row, its tenth's row when the depth
 * was measured, and a row per element. Pure.
 *
 * @param string $day
 * @param int    $page_id
 * @param array  $beacon pg_page_clicks_parse()
 * @param array  $item   the record the rows are of; none: the page's own
 * @return array of pg_page_clicks_row()
 */
function pg_page_clicks_rows($day, $page_id, array $beacon, array $item = array())
{
    $device = $beacon['device'];
    $rows = array(pg_page_clicks_row($day, $page_id, $device, 'view', 0, '', '', '', '', $item));

    if (isset($beacon['tenth']) && ($beacon['tenth'] !== null)) {
        $rows[] = pg_page_clicks_row($day, $page_id, $device, 'depth', (int) $beacon['tenth'], '', '', '', '', $item);
    }

    foreach ($beacon['elements'] as $element) {
        $rows[] = pg_page_clicks_row($day, $page_id, $device, 'element', 0, $element[0], $element[1], $element[2], $element[3], $item);
    }

    return $rows;
}

/**
 * The "other" row of a page, day and device: the clicks on elements past the
 * bound. Pure.
 *
 * @return array pg_page_clicks_row()
 */
function pg_page_clicks_other_row($day, $page_id, $device, array $item = array())
{
    return pg_page_clicks_row($day, $page_id, $device, 'other', 0, '', '', '', '', $item);
}

/**
 * Where an element's click goes: its own row when it already has one or the
 * page has fewer than PG_PAGE_CLICKS_ELEMENTS element rows that day (a
 * record: PG_PAGE_CLICKS_RECORD_ELEMENTS), else the "other" row. Pure.
 *
 * @param int  $counted the page's or the record's element rows of the day
 * @param bool $exists  the element already has its row
 * @param int  $bound
 * @return string 'element' or 'other'
 */
function pg_page_clicks_route($counted, $exists, $bound = PG_PAGE_CLICKS_ELEMENTS)
{
    return ($exists || ((int) $counted < (int) $bound)) ? 'element' : 'other';
}

/**
 * The upsert of one row; id, day, page_id, device, kind, depth, area, role,
 * url and label are bound in that order, then a record's item_type and
 * item_id. A page's own row names neither column, so it is written before
 * the step that adds them as well. Pure.
 *
 * @param bool $record
 * @return string
 */
function pg_page_clicks_upsert_sql($record = false)
{
    return 'INSERT INTO page_click_daily (id, day, page_id, device, kind, depth, area, role, url, label, ' . ($record ? 'item_type, item_id, ' : '') . 'hits, elements)'
        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ' . ($record ? '?, ?, ' : '') . '1, 0)'
        . ' ON DUPLICATE KEY UPDATE hits = hits + 1';
}

/**
 * Raises one row.
 *
 * @param array $row pg_page_clicks_row()
 * @return int 1 a new row, 2 one that was there, 0 not written
 */
function pg_page_clicks_raise(array $row)
{
    $record = ($row['item_id'] > 0);
    $values = array($row['id'], $row['day'], $row['page_id'], $row['device'], $row['kind'],
        $row['depth'], $row['area'], $row['role'], $row['url'], $row['label']);

    if ($record) {
        $values[] = $row['item_type'];
        $values[] = $row['item_id'];
    }

    if (db_q(pg_page_clicks_upsert_sql($record), $values) === false) {
        return 0;
    }

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * Raises a row only when it is there already.
 *
 * @param array $row pg_page_clicks_row()
 * @return bool
 */
function pg_page_clicks_raise_known(array $row)
{
    return (db_q('UPDATE page_click_daily SET hits = hits + 1 WHERE id = ?', array($row['id'])) !== false)
        && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * Whether the records of a page may be given new rows today: the page and
 * its records are under PG_PAGE_CLICKS_RECORDS_ROWS. Read from idx_page_day
 * alone, no further than the bound, and only before a new row.
 *
 * @param string $day
 * @param int    $page_id
 * @return bool
 */
function pg_page_clicks_records_room($day, $page_id)
{
    $result = db_q('SELECT COUNT(*) FROM (SELECT 1 FROM page_click_daily WHERE page_id = ? AND day = ? LIMIT ' . PG_PAGE_CLICKS_RECORDS_ROWS . ') AS counted',
        array((int) $page_id, (string) $day));
    $count = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;

    return $count && ((int) $count[0] < PG_PAGE_CLICKS_RECORDS_ROWS);
}

/**
 * Counts one beacon into the site day: the views row, the tenth's row and a
 * row per element, past the bound the "other" row; for the page, and beside
 * it once more for the record the page shows. Nothing before the step has
 * run, and the page alone while records have no columns yet.
 *
 * @param int   $page_id a page this site signed
 * @param array $beacon  pg_page_clicks_parse()
 * @param array $item    the record this site signed with it
 * @return bool true when the page's views row was raised
 */
function pg_page_clicks_record($page_id, array $beacon, array $item = array())
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !pg_page_clicks_ready()) {
        return false;
    }

    $day = date('Y-m-d');
    $item = pg_page_clicks_item($item);

    if (!pg_page_clicks_count($day, $page_id, $beacon)) {
        return false;
    }

    if (($item['id'] > 0) && pg_page_clicks_records_ready()) {
        pg_page_clicks_count($day, $page_id, $beacon, $item);
    }

    return true;
}

/**
 * Raises the rows of one beacon for the page or for one record of it.
 *
 * @param string $day
 * @param int    $page_id
 * @param array  $beacon pg_page_clicks_parse()
 * @param array  $item   none: the page's own rows
 * @return bool true when the views row was raised
 */
function pg_page_clicks_count($day, $page_id, array $beacon, array $item = array())
{
    $rows = pg_page_clicks_rows($day, $page_id, $beacon, $item);
    $record = ($rows[0]['item_id'] > 0);
    $bound = $record ? PG_PAGE_CLICKS_RECORD_ELEMENTS : PG_PAGE_CLICKS_ELEMENTS;
    $counted = null;

    foreach ($rows as $row) {
        if ($row['kind'] === 'element') {
            if ($counted === null) {
                $views = array();

                foreach (array('desktop', 'mobile', 'tablet') as $device) {
                    $views[] = pg_page_clicks_key($day, $page_id, $device, 'view', 0, '', '', '', '', $item);
                }

                $result = db_q('SELECT COALESCE(SUM(elements), 0) FROM page_click_daily WHERE id IN (?, ?, ?)', $views);
                $sum = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;
                $counted = $sum ? (int) $sum[0] : 0;
                $room = null;
            }

            // An element of a record is looked for first, so the page's rows
            // are counted only when a new one would be made.
            if ($record && pg_page_clicks_raise_known($row)) {
                continue;
            }

            if ($record && ($counted < $bound)) {
                $room = ($room === null) ? pg_page_clicks_records_room($day, $page_id) : $room;
                $counted = $room ? $counted : $bound;
            }

            if (pg_page_clicks_route($counted, false, $bound) === 'other') {
                // Past the bound, an element with its row keeps counting;
                // a new one raises the "other" row.
                if (!$record && pg_page_clicks_raise_known($row)) {
                    continue;
                }

                $row = pg_page_clicks_other_row($day, $page_id, $row['device'], $item);
            }
        }

        $raised = pg_page_clicks_raise($row);

        if (($raised === 0) && ($row['kind'] === 'view')) {
            return false;
        }

        // One affected row is a new row: the element count grows.
        if (($row['kind'] === 'element') && ($raised === 1)) {
            db_q('UPDATE page_click_daily SET elements = elements + 1 WHERE id = ?', array($rows[0]['id']));
            $counted++;
        }
    }

    return true;
}
