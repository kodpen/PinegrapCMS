<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages a design brought to the site, in the site search at once: the
 * save that writes them notes their ids, and a run of
 * update_search_index.php started for the notes writes the lines of these
 * pages and of the records they show, nothing else of the site. A note no
 * such run took is read by the next scheduled run.
 *
 * Loaded by the writers of designs and by update_search_index.php, not by
 * functions.php.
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
 * How long, in seconds, a run started for the noted pages works. What it does
 * not reach is noted again for the next scheduled run.
 */
function pg_search_new_pages_budget()
{
    return 60;
}

/**
 * Page ids as whole numbers above zero, once each. Pure.
 *
 * @param array $ids
 * @return int[]
 */
function pg_search_new_pages_ids($ids)
{
    $out = array();

    foreach ((array) $ids as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            $out[(int) $id] = (int) $id;
        }
    }

    return array_values($out);
}

/**
 * Note pages for the next index run: those of $ids that are in the site
 * search and that the index holds nothing of, neither a line of their own nor
 * one of a record they show. A draft waits until it is on the site. More
 * notes than the setting holds are left to the daily full pass.
 *
 * @param array $ids page ids
 * @return bool whether a page was noted
 */
function pg_search_new_pages_note($ids)
{
    $ids = pg_search_new_pages_ids($ids);

    if (!$ids || !pg_schema_has('config_text')) {
        return false;
    }

    $new = db_values(
        "SELECT page_id FROM page
        WHERE (page_id IN (" . implode(', ', $ids) . ")) AND (page_search = '1')
            AND (page_folder <> '" . (int) pg_page_draft_folder_id() . "')
            AND (page_id NOT IN (SELECT page_id FROM search_items WHERE page_id IN (" . implode(', ', $ids) . ")))");

    return is_array($new) && $new && pg_search_new_pages_keep($new);
}

/**
 * Adds page ids to the note as they are.
 *
 * @param array $ids
 * @return bool
 */
function pg_search_new_pages_keep($ids)
{
    $ids = pg_search_new_pages_ids($ids);

    if (!$ids) {
        return false;
    }

    return db_q(
        "INSERT INTO config_text (name, value) VALUES ('search_pages_due', ?)
        ON DUPLICATE KEY UPDATE value = IF(LENGTH(value) > 60000, value, CONCAT(value, ',', VALUES(value)))",
        array(implode(',', $ids))) !== false;
}

/**
 * What a run out of time did not finish: the pages are noted again and the
 * job is due in a minute.
 *
 * @param int[] $ids
 */
function pg_search_new_pages_leave($ids)
{
    if (pg_search_new_pages_keep($ids)) {
        pg_cron_due_again('update_search_index', 60);
    }
}

/**
 * The noted pages, the note taken away here: a page that ends a run is not
 * read by the next one again. An id noted meanwhile stays for the next run.
 *
 * @return int[]
 */
function pg_search_new_pages_take()
{
    $value = pg_schema_has('config_text') ? (string) db_value("SELECT value FROM config_text WHERE name = 'search_pages_due'") : '';

    if ($value === '') {
        return array();
    }

    db_q("DELETE FROM config_text WHERE (name = 'search_pages_due') AND (value = ?)", array($value));

    return pg_search_new_pages_ids(explode(',', $value));
}

/**
 * What an index run reads for the noted pages: the pages themselves (the
 * run's own scope then leaves out a page that is gone, off the search or in
 * an archived folder), and the records without a line that a list shows to
 * everybody on one of them.
 *
 * @param int[] $ids pg_search_new_pages_take()
 * @return array pages (int[]), records (reference code => true)
 */
function pg_search_new_pages_targets($ids)
{
    $ids = pg_search_new_pages_ids($ids);
    $targets = array('pages' => $ids, 'records' => array());

    if (!$ids) {
        return $targets;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');

    foreach (pg_search_open_lists() as $open) {
        if (in_array((int) $open['page_id'], $ids, true)) {
            $targets['records'] += pg_search_index_delta_new_of_list($open);
        }
    }

    return $targets;
}

/**
 * Two target lists of the index run as one. Pure.
 *
 * @param array $one pages, records
 * @param array $two pages, records
 * @return array pages, records
 */
function pg_search_new_pages_merge(array $one, array $two)
{
    return array(
        'pages'   => pg_search_new_pages_ids(array_merge($one['pages'], $two['pages'])),
        'records' => $one['records'] + $two['records'],
    );
}
