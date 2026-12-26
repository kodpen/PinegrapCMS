<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which records a decided change wrote, for the panel screens
 * that are open meanwhile: a card just applied or taken back carries their
 * kind and number, and the page hands those to its lists and forms
 * (assets/js/pg_record_follow.js), which read the values again through their
 * own source. No value of a record is in here.
 *
 * Loaded with require_once where a talk's cards are built, never by
 * bootstrap.php.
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
 * How long after its decision a card still names its records, in seconds. A
 * talk opened later is read by a screen that was drawn after the change.
 */
define('WS_CHANGE_OPEN_SECONDS', 600);

/**
 * The records one change wrote: of a bulk change every record it went
 * through, of a product group or a variant set the products it put in or
 * took out as well. A record that a deletion, or the undo of its making,
 * took away is marked gone. Pure.
 *
 * @param array $row   ws_ai_changes
 * @param array $types ws_change_types()
 * @return array[] array('kind' => the record's tag, 'id', 'gone' => true)
 */
function ws_change_open_records($row, $types)
{
    $status = (string) ($row['status'] ?? '');
    $type = (string) ($row['record_type'] ?? '');

    if (!in_array($status, array('applied', 'undone'), true) || !isset($types[$type])) {
        return array();
    }

    $action = (string) ($row['action'] ?? 'update');
    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $fields = is_array($fields) ? $fields : array();
    $kind = ((string) $types[$type]['tag'] !== '') ? (string) $types[$type]['tag'] : $type;
    $found = array();

    if ($action === 'bulk') {
        $action = (string) ($fields['action'] ?? 'update');
        $ids = ws_bulk_record_ids($fields, (array) json_decode((string) ($row['snapshot'] ?? ''), true));
    } else {
        $ids = array((int) ($row['record_id'] ?? 0));

        foreach ($fields as $item) {
            $name = is_array($item) ? (string) ($item['name'] ?? '') : '';
            $field = ($name !== '') ? ws_change_field($types[$type], $name) : null;

            if (is_array($field) && ($field[0] === 'ids') && ($field[1] === 'product')) {
                foreach ((array) ($item['to'] ?? array()) as $id) {
                    $found['product:' . (int) $id] = array('kind' => 'product', 'id' => (int) $id);
                }
            }
        }
    }

    $gone = ($action === (($status === 'undone') ? 'create' : 'delete'));

    foreach ($ids as $id) {
        $found[$kind . ':' . (int) $id] = array('kind' => $kind, 'id' => (int) $id) + ($gone ? array('gone' => true) : array());
    }

    return array_values(array_filter($found, function ($one) {
        return $one['id'] > 0;
    }));
}

/**
 * The records of the changes decided a moment ago, read once for all the
 * cards of a talk. A card whose record the reader may not see names none.
 *
 * @param array[] $changes entries of ws_changes_map()
 * @return array change id => ws_change_open_records()
 */
function ws_change_open_records_of($changes)
{
    $ids = array();

    foreach ($changes as $change) {
        if (in_array((string) ($change['status'] ?? ''), array('applied', 'undone'), true) && empty($change['hidden'])) {
            $ids[] = (int) ($change['id'] ?? 0);
        }
    }

    if (!$ids) {
        return array();
    }

    $since = time() - WS_CHANGE_OPEN_SECONDS;
    $types = ws_change_types();
    $out = array();

    foreach ((array) db_items("SELECT id, record_type, record_id, action, fields, snapshot, status FROM ws_ai_changes
        WHERE id IN (" . implode(',', $ids) . ") AND ((decided_at >= '" . $since . "') OR (undone_at >= '" . $since . "'))") as $row) {
        $records = ws_change_open_records($row, $types);

        // The variants that stay in a set are written with it.
        if (((string) $row['record_type'] === 'variant_set') && ((int) $row['record_id'] > 0)) {
            foreach ((array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . (int) $row['record_id'] . "'") as $id) {
                $records[] = array('kind' => 'product', 'id' => (int) $id);
            }
        }

        if ($records) {
            $out[(int) $row['id']] = $records;
        }
    }

    return $out;
}

/**
 * The records of changes just decided from a channel's cards, in one list:
 * the answer's 'changed', which the Workspace's screen tells the person's
 * other tabs (window.pgRecordsChanged()).
 *
 * @param int[] $ids ws_ai_changes
 * @return array[] ws_change_open_records()
 */
function ws_change_open_records_told($ids)
{
    $records = ws_change_open_records_of(array_map(function ($id) {
        return array('id' => (int) $id, 'status' => 'applied');
    }, (array) $ids));

    return $records ? array_merge(...array_values($records)) : array();
}

/**
 * A talk's cards with the records their changes wrote. Pure.
 *
 * @param array[] $cards   ws_talk_change_card()
 * @param array   $records ws_change_open_records_of()
 * @return array[]
 */
function ws_change_cards_open_records($cards, $records)
{
    foreach ($cards as $index => $card) {
        if (is_int($card['id'] ?? null) && isset($records[$card['id']])) {
            $cards[$index]['changed'] = $records[$card['id']];
        }
    }

    return $cards;
}
