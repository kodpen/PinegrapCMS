<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an order's number an assistant wrote inside a tag, which holds
 * the record's id (<#order:1731> for the order #1731), put right from the
 * card made with the same answer, from the orders a side read of the request
 * looked at, or from what the assistant was told. Loaded where an answer is
 * stored.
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
 * card's are; and a tag that opens an order nobody read, with its own number
 * behind it (ws_answer_number_twice_said()). An id the request was given as
 * an order's is never taken for a number.
 *
 * @param array  $row   ws_ai_requests row
 * @param array  $state asides_done, seen, messages
 * @param string $text
 * @return string
 */
function ws_answer_aside_numbers_said($row, $state, $text)
{
    $rows = array();
    $read = array();
    $seen = (array) ($state['seen'] ?? array());

    foreach ((array) ($state['asides_done'] ?? array()) as $done) {
        foreach ((array) ($done['orders'] ?? array()) as $id => $number) {
            $read[(int) $id] = (string) $number;
        }
    }

    foreach ($read as $id => $number) {
        if (!isset($read[(int) $number]) && !in_array('order:' . (int) $number, $seen, true) && !ws_answer_order_id_given($state, (int) $number)) {
            $rows[] = array('id' => $id, 'number' => $number);
        }
    }

    if (!$rows) {
        return (string) $text;
    }

    $asker = ws_ai_viewer((int) $row['requested_by']);
    $text = ws_answer_order_numbers_said($text, $asker, array(array('type' => 'order', 'action' => 'bulk', 'fields' => array('rows' => $rows))));

    // The state keeps the last 500 records (ws_ai_seen_add()): with that many
    // an order read earlier may be missing from it, so nothing is certain.
    return (count($seen) < 500) ? ws_answer_number_twice_said($text, $asker, $rows) : $text;
}

/**
 * Whether what the assistant was told names an order by this id: the order_id
 * of a return or a gift card, which is no tag and so not in seen. Pure.
 *
 * @param array $state messages
 * @param int   $id
 * @return bool
 */
function ws_answer_order_id_given($state, $id)
{
    // Beside the id: the quotes of JSON, with their escapes in a text of it.
    return ws_answer_was_told($state, '/(?<!purchase_)order[_ ]id[\\\\"\':=\s]{1,12}' . (int) $id . '(?![0-9])/i');
}

/**
 * Whether a pattern stands in what the assistant was told: every message but
 * its own. Pure.
 *
 * @param array  $state   messages
 * @param string $pattern
 * @return bool
 */
function ws_answer_was_told($state, $pattern)
{
    foreach ((array) ($state['messages'] ?? array()) as $message) {
        $content = $message['content'] ?? '';
        $content = is_string($content) ? $content : (string) json_encode($content, JSON_UNESCAPED_UNICODE);

        if ((($message['role'] ?? '') !== 'assistant') && preg_match($pattern, $content)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the assistant knows this only as an order's number: it was told
 * #1790, order 1790 or that order_number, and neither a tag nor an id 1790.
 * False where an id told earlier may be missing: 500 records in seen
 * (ws_ai_seen_add()), or a conversation made shorter (ai_refusal.php). Pure.
 *
 * @param array $state  messages, seen, asides_done, shortened
 * @param int   $number
 * @return bool
 */
function ws_answer_is_told_number($state, $number)
{
    $number = (int) $number;
    $seen = (array) ($state['seen'] ?? array());

    if ((count($seen) >= 500) || !empty($state['shortened']) || in_array('order:' . $number, $seen, true)) {
        return false;
    }

    foreach ((array) ($state['asides_done'] ?? array()) as $done) {
        if (isset($done['orders'][$number])) {
            return false;
        }
    }

    // The id of another kind holds a tag back too: which kind it was is not
    // always told beside it.
    // The sentences are in the person's language: "Order 1790", in Turkish
    // "1790 numaralı sipariş".
    return ws_answer_was_told($state, '/(?:(?<!&)#|\b(?:order|sipariş|bestellung|commande|pedido) |order_number[\\\\"\':=\s]{1,12})' . $number . '(?![0-9])'
            . '|(?<![0-9])' . $number . ' numaralı (?:\w+ )?sipariş/iu')
        && !ws_answer_was_told($state, '/(?:<#order:|(?<![a-z])(?:[a-z]+[_ ])*id[\\\\"\':=\s]{1,12})' . $number . '(?![0-9])/i');
}

/**
 * An answer whose order tags hold no number the assistant was told as one
 * (ws_answer_is_told_number()), as the warning of a booking's card names the
 * order that is cancelled too. Such a tag gets the id of the one order of
 * that number the person who asked may open; with none, the number stands
 * there as it was told, the same for an order they may not open and for none
 * at all. An order without a number is named by its id, so its tag stays.
 *
 * @param array  $row   ws_ai_requests row
 * @param array  $state messages, seen, asides_done, shortened
 * @param string $text
 * @return string
 */
function ws_answer_told_numbers_said($row, $state, $text)
{
    if (!preg_match_all('/<#order:([0-9]{1,10})>/', (string) $text, $tags)) {
        return (string) $text;
    }

    $numbers = array_filter(array_unique(array_map('intval', $tags[1])), function ($number) use ($state) {
        return ($number > 0) && ws_answer_is_told_number($state, $number);
    });
    $asker = $numbers ? ws_ai_viewer((int) $row['requested_by']) : null;

    if (!$asker) {
        return (string) $text;
    }

    $in = implode(', ', $numbers);
    $orders = array();
    $tokens = array();

    foreach (db_items("SELECT id, order_number FROM orders WHERE order_number IN (" . $in . ") OR id IN (" . $in . ")") ?: array() as $order) {
        $orders[(int) $order['id']] = (int) $order['order_number'];
        $tokens[] = array('sigil' => '#', 'type' => 'order', 'id' => (int) $order['id']);
    }

    $resolved = $tokens ? ws_refs_resolve($asker, $tokens) : array();

    return (string) preg_replace_callback('/#?<#order:([0-9]{1,10})>/', function ($tag) use ($numbers, $orders, $resolved) {
        $number = (int) $tag[1];

        if (!in_array($number, $numbers, true)) {
            return $tag[0];
        }

        $ids = array_keys($orders, $number, true);
        $id = (count($ids) === 1) ? $ids[0] : ((!$ids && (($orders[$number] ?? null) === 0)) ? $number : 0);

        return !empty($resolved['order:' . $id]['known']) ? '<#order:' . $id . '>' : '#' . $number;
    }, (string) $text);
}

/**
 * <#order:1746> (1746), where 1746 is the number of one order that was read
 * and the id of another record: the number written twice says which was
 * meant. It may be called a number there and be followed by more: "(no. 1746)",
 * "(1746, $520.00)". Each tag is judged by what stands right behind it; one whose order
 * has that number itself stays, and so does one whose order cannot be opened.
 *
 * @param string     $text
 * @param array|null $asker ws_ai_viewer()
 * @param array[]    $rows  id and number of orders, none of whose numbers is the id of an order read
 * @return string
 */
function ws_answer_number_twice_said($text, $asker, $rows)
{
    $twice = '/<#order:([0-9]{1,10})>(?=[*_]{0,3}[ \x{00A0}]?\((?i:(?:order|sipariş|number|numara|no|nr)[.:]{0,2} ?){0,2}#?\1(?:\)|[,;] ))/u';

    if (!$asker || !preg_match_all($twice, (string) $text, $tags)) {
        return (string) $text;
    }

    $ids = array();
    $tokens = array();

    foreach ($rows as $order) {
        if (in_array($order['number'], $tags[1], true)) {
            $ids[$order['number']][$order['id']] = $order['id'];
            $tokens[$order['id']] = array('sigil' => '#', 'type' => 'order', 'id' => (int) $order['id']);
            $tokens[(int) $order['number']] = array('sigil' => '#', 'type' => 'order', 'id' => (int) $order['number']);
        }
    }

    $resolved = $tokens ? ws_refs_resolve($asker, array_values($tokens)) : array();

    return (string) preg_replace_callback($twice, function ($tag) use ($ids, $resolved) {
        $orders = $ids[$tag[1]] ?? array();
        $id = (int) reset($orders);
        $own = (string) ($resolved['order:' . (int) $tag[1]]['label'] ?? '');

        return ((count($orders) === 1) && !empty($resolved['order:' . $id]['known']) && ($own !== ws_order_ref_label(array('order_number' => $tag[1]))))
            ? '<#order:' . $id . '>' : $tag[0];
    }, (string) $text);
}
