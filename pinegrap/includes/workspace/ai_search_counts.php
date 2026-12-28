<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a search tells the model of how many records there are:
 * count is always how many there are that the person who asked may see, never
 * the length of the page it lists; where that is not known, shown and a
 * sentence that there may be more. Loaded by the searches that answer a list.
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
 * How many, for a list the model reads. Pure.
 *
 * @param int      $shown how many are listed
 * @param bool     $whole the list holds every one there is
 * @param int|null $total how many there are, when it was counted
 * @return array count; or count, shown and more; or shown and more
 */
function ws_search_count_told($shown, $whole, $total = null)
{
    if ($whole) {
        return array('count' => (int) $shown);
    }

    if (($total !== null) && ($total >= $shown)) {
        return array('count' => (int) $total) + (($total > $shown) ? array('shown' => (int) $shown,
            'more' => 'Cut: ' . (int) $shown . ' of the ' . (int) $total . ' are listed. count is how many there are.') : array());
    }

    return array('shown' => (int) $shown,
        'more' => 'Cut: shown is how many are listed here, not how many there are; there may be more. For a count call read_report where a report has it; else say the number is not known.');
}

/**
 * How many records of a kind a word finds, counted under the search's own
 * conditions and the reader's scope (ws_ref_search_where()); null for a kind
 * whose rights are not in the query.
 *
 * @param array  $asker
 * @param string $type
 * @param string $query
 * @return int|null
 */
function ws_search_count_records($asker, $type, $query)
{
    // Who opens a file (pg_file_open()) is asked of each found one.
    if (($type === 'file') || !in_array($type, ws_ref_search_scoped_kinds(), true)) {
        return null;
    }

    $total = db_value("SELECT COUNT(*) FROM " . ws_record_kinds()[$type]['search']['from'] . " WHERE " . ws_ref_search_where($asker, $type, trim((string) $query)));

    return is_numeric($total) ? (int) $total : null;
}
