<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an order's number an assistant wrote inside a tag, which holds
 * the record's id (<#order:1731> for the order #1731), put right from the
 * card made with the same answer, or from the orders a side read of the
 * request looked at. Loaded where an answer is stored.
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
 * An answer whose order tags hold ids. A tag is changed only where it opens
 * no order for the person who asked and its number is that of exactly one
 * order of the answer's cards of rows, which they may open. A tag that opens
 * an order stays, as it may be the one that was meant.
 *
 * @param string     $text
 * @param array|null $asker ws_ai_viewer()
 * @param array[]    $rows  ws_changes_input() rows
 * @return string
 */
function ws_answer_order_numbers_said($text, $asker, $rows)
{
    if (!$asker || !preg_match_all('/<#order:([0-9]{1,10})>/', (string) $text, $tags)) {
        return (string) $text;
    }

    $ids = array();

    foreach ((array) $rows as $row) {
        if (((string) ($row['action'] ?? '') !== 'bulk') || ((string) ($row['type'] ?? '') !== 'order')) {
            continue;
        }

        foreach ((array) ($row['fields']['rows'] ?? array()) as $order) {
            if (in_array((string) ($order['number'] ?? ''), $tags[1], true)) {
                $ids[(string) $order['number']][(int) $order['id']] = (int) $order['id'];
            }
        }
    }

    if (empty($ids)) {
        return (string) $text;
    }

    $tokens = array();

    foreach (array_unique(array_merge(array_keys($ids), array_merge(...array_values($ids)))) as $id) {
        $tokens[] = array('sigil' => '#', 'type' => 'order', 'id' => (int) $id);
    }

    $resolved = ws_refs_resolve($asker, $tokens);

    foreach ($ids as $number => $orders) {
        $id = (int) reset($orders);

        if ((count($orders) === 1) && empty($resolved['order:' . (int) $number]['known']) && !empty($resolved['order:' . $id]['known'])) {
            $text = str_replace('<#order:' . $number . '>', '<#order:' . $id . '>', $text);
        }
    }

    return (string) $text;
}

/**
 * The same for the orders the request's side reads looked at
 * (ws_side_read_order_numbers()), which are known by id and number as a
 * card's are.
 *
 * @param array  $row   ws_ai_requests row
 * @param array  $state asides_done
 * @param string $text
 * @return string
 */
function ws_answer_aside_numbers_said($row, $state, $text)
{
    $rows = array();

    foreach ((array) ($state['asides_done'] ?? array()) as $done) {
        foreach ((array) ($done['orders'] ?? array()) as $id => $number) {
            $rows[] = array('id' => (int) $id, 'number' => (string) $number);
        }
    }

    return $rows
        ? ws_answer_order_numbers_said($text, ws_ai_viewer((int) $row['requested_by']), array(array('type' => 'order', 'action' => 'bulk', 'fields' => array('rows' => $rows))))
        : (string) $text;
}
