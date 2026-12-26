<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the names of the records a job of the "Complete with an
 * assistant" flow box worked on, as its reader may read them at the moment
 * they are given. A job keeps the title a record had when it was taken;
 * every place that says it (the API's answer, the work card, the run's job
 * record, a trial, "See the difference") asks here first. Loaded by those
 * places, not with the module.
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
 * A job's items with the titles they were given when the job took them kept
 * only where the reader may open the record now; one that is closed or gone
 * reads "A record". An application without the scope that reads such a
 * record is given its kind and number (change_scopes.php). The records are
 * read in sets, however many items there are.
 *
 * @param array|null $reader null for nobody: no record is named
 * @param array[]    $items  ws_assist_items
 * @return array[]
 */
function ws_assist_api_items_as_read($reader, $items)
{
    $types = ws_change_types();
    $scopes = $reader['record_scopes'] ?? null;
    $tokens = array();
    $comments = array();
    $ids = array();

    foreach ($items as $item) {
        if ((string) $item['record_type'] === 'comment') {
            $ids[] = (int) $item['record_id'];
        }
    }

    foreach ($ids ? (array) db_items("SELECT id, page_id FROM comments WHERE id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $comments[(int) $row['id']] = (int) $row['page_id'];
    }

    foreach ($items as $index => $item) {
        $type = (string) $item['record_type'];
        $id = (int) $item['record_id'];

        // A comment is open with the page it stands on.
        $tokens[$index] = ($type === 'comment') ? array('sigil' => '#', 'type' => 'page', 'id' => $comments[$id] ?? 0)
            : array('sigil' => '#', 'type' => isset($types[$type]) ? (string) $types[$type]['tag'] : $type, 'id' => $id);
    }

    $refs = $reader ? ws_refs_resolve($reader, array_filter($tokens, function ($token) {
        return $token['type'] !== '';
    })) : array();

    foreach ($items as $index => $item) {
        $type = (string) $item['record_type'];
        $tag = isset($types[$type]) ? (string) $types[$type]['tag'] : $type;
        $token = $tokens[$index];

        if (($scopes !== null) && !(($tag !== '') ? ws_change_kind_read($tag, $scopes) : in_array(ws_change_own_scope($types[$type]), $scopes, true))) {
            $items[$index]['title'] = ($tag !== '') ? ws_change_kind_numbered($tag, $item['record_id']) : $types[$type]['label'] . ' #' . (int) $item['record_id'];
            continue;
        }

        // A kind without a tag has no door of its own but its right.
        $open = ($token['type'] !== '') ? !empty($refs[$token['type'] . ':' . $token['id']]['known']) : ($reader && ws_change_allowed($reader, $type));

        if (!$open) {
            $items[$index]['title'] = lang('A record');
        }
    }

    return $items;
}

/**
 * The lines of a job's log that say a record was read, their titles as
 * ws_assist_api_items_as_read() gives them; other lines stay as they are.
 *
 * @param array|null $reader
 * @param array[]    $lines ws_assist_log_lines()
 * @return array[]
 */
function ws_assist_lines_as_read($reader, $lines)
{
    $read = array();

    foreach ($lines as $index => $line) {
        if (((string) ($line['kind'] ?? '') === 'record_read') && isset($line['values']['title'])) {
            $read[$index] = array('record_type' => (string) ($line['values']['record_type'] ?? ''), 'record_id' => (int) ($line['values']['record_id'] ?? 0), 'title' => (string) $line['values']['title']);
        }
    }

    foreach ($read ? ws_assist_api_items_as_read($reader, $read) : array() as $index => $item) {
        $lines[$index]['values']['title'] = $item['title'];
    }

    return $lines;
}
