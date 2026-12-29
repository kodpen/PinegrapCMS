<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change whose record is in a Recycle Bin. Nothing is
 * written to such a record, and since it can be restored the change waits:
 * the press is refused with where the record is, the card says it, and after
 * a restore Apply works. A record that is gone for good: change_gone.php.
 *
 * Read by the table a kind writes to, so every kind over a page, a file, a
 * product or a product group is held to it.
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
 * The tables whose rows go to a Recycle Bin.
 *
 * @return array table => key, column (the row's folder, or its mark), folder
 *               (the file manager's bin, which is a folder), says
 */
function ws_change_bin_tables()
{
    return array(
        'products'       => array('key' => 'id', 'column' => 'recycled', 'folder' => false, 'says' => lang('The product is in the Recycle Bin. Restore it to apply this change.')),
        'product_groups' => array('key' => 'id', 'column' => 'recycled', 'folder' => false, 'says' => lang('The product group is in the Recycle Bin. Restore it to apply this change.')),
        'page'           => array('key' => 'page_id', 'column' => 'page_folder', 'folder' => true, 'says' => lang('The page is in the Recycle Bin. Restore it to apply this change.')),
        'files'          => array('key' => 'id', 'column' => 'folder', 'folder' => true, 'says' => lang('The file is in the Recycle Bin. Restore it to apply this change.')),
    );
}

/**
 * Why a change cannot be written to its record now: it is in the Recycle
 * Bin; '' when it is not. A new record is in none, and a deletion has its own
 * answer (ws_change_delete_blocked(), ws_change_check()).
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $record its row (ws_change_record())
 * @return string
 */
function ws_change_binned_refusal($type, $action, $record)
{
    $table = (string) (ws_change_types()[$type]['table'] ?? '');
    $bin = ws_change_bin_tables()[$table] ?? null;

    if (!$bin || !is_array($record) || in_array($action, array('create', 'delete'), true) || !isset($record[$bin['column']])) {
        return '';
    }

    $binned = $bin['folder']
        ? (ws_change_recycle_ready() && pg_recycle_is_inside((int) $record[$bin['column']]))
        : !empty($record[$bin['column']]);

    return $binned ? $bin['says'] : '';
}

/**
 * Of the changes that wait, those whose record is in the Recycle Bin, read
 * once a table.
 *
 * @param array[] $rows  ws_ai_changes
 * @param array   $types ws_change_types()
 * @return array change id => what its card says
 */
function ws_change_binned_said($rows, $types)
{
    $bins = ws_change_bin_tables();
    $asked = array();
    $said = array();

    foreach ($rows as $row) {
        $table = (string) ($types[(string) $row['record_type']]['table'] ?? '');

        if (isset($bins[$table]) && ((string) $row['status'] === 'pending') && ((int) $row['record_id'] > 0)
            && !in_array((string) ($row['action'] ?? 'update'), array('create', 'delete', 'bulk'), true)) {
            $asked[$table][(int) $row['record_id']][] = (int) $row['id'];
        }
    }

    foreach ($asked as $table => $records) {
        $bin = $bins[$table];

        if ($bin['folder'] ? !ws_change_recycle_ready() : !ws_change_catalog_bin()) {
            continue;
        }

        $inside = array();

        foreach (db_items("SELECT " . $bin['key'] . " AS id, " . $bin['column'] . " AS place FROM " . $table . " WHERE " . $bin['key'] . " IN (" . implode(',', array_keys($records)) . ")") as $record) {
            $place = (int) $record['place'];

            if (!isset($inside[$place])) {
                $inside[$place] = $bin['folder'] ? pg_recycle_is_inside($place) : ($place !== 0);
            }

            if ($inside[$place]) {
                $said += array_fill_keys($records[(int) $record['id']], $bin['says']);
            }
        }
    }

    return $said;
}

/**
 * The cards of those changes, each with where its record is under its rows
 * and its buttons as they were. A reader the record is closed to is not told.
 * Pure.
 *
 * @param array $said ws_change_binned_said()
 * @param array $out  ws_changes_map(): the cards by message or request
 * @return array $out
 */
function ws_change_binned_told($said, $out)
{
    foreach ($said ? $out : array() as $key => $entries) {
        foreach ($entries as $index => $entry) {
            $line = (string) ($said[(int) $entry['id']] ?? '');

            if (($line !== '') && empty($entry['hidden'])) {
                $out[$key][$index]['binned'] = $line;
                $out[$key][$index]['note'] = trim((string) ($entry['note'] ?? '') . ' ' . $line);
            }
        }
    }

    return $out;
}
