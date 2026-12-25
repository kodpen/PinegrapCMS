<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rows of a long export, read a portion at a time.
 *
 * A list read in one query is held whole: 50,000 contacts or 20,000 products
 * with their prices took more than half of a 128 MB limit before the first
 * line was written. The ids are light, so they are read at once, in the order
 * of the file; the rows are then read by id, a portion at a time, while the
 * file is written:
 *
 *     $ids = pg_export_ids("SELECT contacts.id FROM contacts ... ORDER BY contacts.last_name, contacts.id");
 *
 *     foreach (pg_export_rows($ids, function ($portion) {
 *         return db_items("SELECT ... FROM contacts WHERE id IN (" . implode(',', $portion) . ")", 'id');
 *     }) as $contact) { ... }
 *
 * An order that leaves rows equal ends in the id: without it the database
 * may give them in another order each time.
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
 * The first column of a query, as whole numbers. A query that fails ends
 * the request (pg_db_failed()), so a list that could not be read never
 * passes for an empty one.
 *
 * @param string $sql
 * @param array  $params the values of its ? (db_q())
 * @return array
 */
function pg_export_ids($sql, array $params = array())
{
    $result = db_q($sql, $params) or pg_db_failed();
    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    mysqli_free_result($result);

    return $ids;
}

/**
 * The rows of $ids in the order of $ids. The next portion is read when the
 * last row of the one before has been taken; a row deleted since its id was
 * read is left out.
 *
 * @param array    $ids
 * @param callable $read    array of ids => their rows, each under its id, in any order
 * @param int      $at_once how many are read together
 * @return Generator
 */
function pg_export_rows(array $ids, callable $read, $at_once = 500)
{
    foreach (array_chunk($ids, max(1, (int) $at_once)) as $portion) {
        $rows = $read($portion);

        foreach ($portion as $id) {
            if (isset($rows[$id])) {
                yield $rows[$id];
            }
        }
    }
}
