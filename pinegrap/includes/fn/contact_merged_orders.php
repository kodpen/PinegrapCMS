<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders a contact got by a merge, and what they gave. A counter sale to
 * a contact without an account gives nobody its reward points and its folder,
 * and a merge gives them to nobody either; its membership days went to the
 * merged contact and are there after the merge only when that contact's
 * membership stayed. A cancellation, a refund and a restore read it here.
 *
 * The audit trail knows it: the merge line of the contact that stays names
 * the orders moved to it in merged_orders, by the contact they came from
 * (pg_contact_merge_audit()), and the orders that stood cancelled at the merge
 * in cancelled_orders, and in membership_from the contact whose membership,
 * that is its end date, stayed: the member number may be another one's
 * (pg_contact_merge_membership()). The days the contact that stays had bought
 * itself fell away when its membership is the one that went. A merge whose
 * line names none, or whose line the trail no longer keeps, is not known
 * here. A sale whose own line says
 * whom it gave its points and folder to (includes/fn/order_rights_given.php)
 * is read by that line; its membership days are read here all the same.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_given.php');

/** The most orders a merge line names: past the trail's limit it would keep field names alone. */
if (!defined('PG_CONTACT_MERGE_ORDERS_MAX')) {
    define('PG_CONTACT_MERGE_ORDERS_MAX', 4000);
}

/**
 * The placed orders a merge is about to move, for its line of the trail. A
 * cart gave nothing yet and is left out: what it gives comes after the merge.
 * Asked before anything is moved.
 *
 * @param int[] $merged_ids the contacts merged away
 * @return array contact id => order ids; empty for none, or for more than a
 *               line holds
 */
function pg_contact_merge_orders(array $merged_ids)
{
    $merged_ids = array_filter(array_map('intval', $merged_ids));

    if (!$merged_ids || !pg_audit_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');
    $left = pg_contact_holder_left('orders', pg_contact_holders()['orders'], pg_contact_since_list($merged_ids));
    $rows = db_items("SELECT id, contact_id FROM orders
        WHERE (contact_id IN (" . implode(', ', $merged_ids) . ")) AND (status <> 'incomplete')" . ($left ? " AND (id NOT IN (" . implode(', ', $left) . "))" : '') . "
        ORDER BY id LIMIT " . (PG_CONTACT_MERGE_ORDERS_MAX + 1));
    $orders = array();

    if (!is_array($rows) || (count($rows) > PG_CONTACT_MERGE_ORDERS_MAX)) {
        return array();
    }

    foreach ($rows as $row) {
        $orders[(int) $row['contact_id']][] = (int) $row['id'];
    }

    return $orders;
}

/**
 * The cancelled orders that sold membership days, of the contacts of a merge,
 * for its line of the trail: what they gave was taken back already, so their
 * days do not fall away with it. Asked before anything is moved.
 *
 * @param int[] $contact_ids the contact that stays and those merged away
 * @param int   $named       the orders the line names already
 * @return string order ids with commas, '' for none, or for more than a line
 *                holds
 */
function pg_contact_merge_cancelled_orders(array $contact_ids, $named = 0)
{
    $ids = implode(', ', array_filter(array_map('intval', $contact_ids)));

    if (($ids === '') || !pg_audit_ready()) {
        return '';
    }

    $sold = "SELECT orders.id FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (orders.status = 'cancelled') AND (products.membership_renewal > 0)";
    $orders = db_values($sold . " AND (orders.contact_id IN (" . $ids . "))
        UNION " . $sold . " AND (orders.user_id IN (SELECT user.user_id FROM user WHERE user.user_contact IN (" . $ids . ")))");

    return (is_array($orders) && ((count($orders) + (int) $named) <= PG_CONTACT_MERGE_ORDERS_MAX)) ? implode(',', $orders) : '';
}

/**
 * The contact whose membership a merge keeps, by its dates; the member number
 * may be another one's. The merge line names it. Pure.
 *
 * @param array $keep
 * @param array $merged  in the order of the merge
 * @return int 0 when none of them has a membership
 */
function pg_contact_merge_membership_from(array $keep, array $merged)
{
    $best = $keep;

    foreach ($merged as $row) {
        if (pg_contact_merge_membership_reach($row) > pg_contact_merge_membership_reach($best)) {
            $best = $row;
        }
    }

    return (pg_contact_merge_membership_reach($best) > 0) ? (int) $best['id'] : 0;
}

/**
 * What a merge line says of the membership of the contact that stays. A line
 * that does not name whose membership stayed is of a time when the member
 * number and the dates came from one contact: a change of either tells it.
 * Pure.
 *
 * @param array $line  audit_log id, entity_id and created_at
 * @param array $after its after side
 * @return array line (its id), at (Unix time), day (Y-m-d), dropped (whether
 *               the contact's own membership is the one that went), cancelled
 *               (order id => anything, those that stood cancelled then)
 */
function pg_contact_merge_membership_read(array $line, array $after)
{
    return array(
        'line'      => (int) $line['id'],
        'at'        => (int) $line['created_at'],
        'day'       => date('Y-m-d', (int) $line['created_at']),
        'dropped'   => isset($after['membership_from']) ? ((int) $after['membership_from'] !== (int) $line['entity_id'])
            : (bool) array_intersect_key($after, array('member_id' => 1, 'expiration_date' => 1)),
        'cancelled' => array_flip(array_map('intval', array_filter(explode(',', (string) ($after['cancelled_orders'] ?? ''))))),
    );
}

/**
 * The merges in which a contact that stayed lost the membership it had.
 *
 * @param int $contact_id
 * @param int $before only merge lines before this one, 0 for all of them
 * @return array[] pg_contact_merge_membership_read(), oldest first
 */
function pg_contact_membership_dropped($contact_id, $before = 0)
{
    $merges = array();

    if (((int) $contact_id <= 0) || !pg_audit_ready()) {
        return $merges;
    }

    $lines = db_items("SELECT id, entity_id, created_at, after_json FROM audit_log
        WHERE (entity_type = 'contact') AND (entity_id = '" . (int) $contact_id . "') AND (action = 'merge')" . (($before > 0) ? " AND (id < '" . (int) $before . "')" : '') . "
        ORDER BY id");

    foreach (is_array($lines) ? $lines : array() as $line) {
        $merge = pg_contact_merge_membership_read($line, (array) json_decode((string) $line['after_json'], true));

        if ($merge['dropped'] && (($before > 0) || pg_contact_since_holds($contact_id, $line['created_at']))) {
            $merges[] = $merge;
        }
    }

    return $merges;
}

/**
 * The day the membership days a contact's own order sold fell away. Pure.
 *
 * @param array[] $merges     pg_contact_membership_dropped()
 * @param int     $order_id
 * @param int     $order_date Unix time
 * @return string Y-m-d of the last such merge, '' for none
 */
function pg_order_membership_dropped_day(array $merges, $order_id, $order_date)
{
    $day = '';

    foreach ($merges as $merge) {
        if (((int) $order_date <= $merge['at']) && !isset($merge['cancelled'][(int) $order_id])) {
            $day = $merge['day'];
        }
    }

    return $day;
}

/**
 * Those of a merged contact's orders whose days had fallen away before, when
 * it was the one that stayed itself.
 *
 * @param int   $contact_id
 * @param int[] $order_ids
 * @param int   $before the merge line that moved them
 * @return array order id => day
 */
function pg_contact_orders_dropped($contact_id, array $order_ids, $before)
{
    $merges = $order_ids ? pg_contact_membership_dropped($contact_id, $before) : array();
    $days = array();

    foreach ($merges ? (array) db_items("SELECT id, order_date FROM orders WHERE id IN (" . implode(', ', array_map('intval', $order_ids)) . ")") : array() as $order) {
        $days[(int) $order['id']] = pg_order_membership_dropped_day($merges, $order['id'], $order['order_date']);
    }

    return array_filter($days);
}

/**
 * Whether the membership a merged contact had is the one that stayed. The
 * merge line names whose it is. An older one holds only what changed on the
 * contact that stays, so a membership it does not name is that contact's own,
 * and of several merged contacts the one whose card had it is meant. Pure.
 *
 * @param array      $after the merge line's after side
 * @param array|null $card  the merged contact's card as it was; null when it
 *                          was the only one merged
 * @param int        $contact_id the merged contact
 * @return bool false also when it cannot be told
 */
function pg_contact_merged_membership_stayed(array $after, $card, $contact_id)
{
    if (isset($after['membership_from'])) {
        return (int) $after['membership_from'] === (int) $contact_id;
    }

    $taken = array_intersect_key($after, array('member_id' => 1, 'expiration_date' => 1));

    if ($card === null) {
        return (bool) $taken;
    }

    foreach ($taken as $column => $value) {
        if (!array_key_exists($column, $card) || ((string) $card[$column] !== (string) $value)) {
            return false;
        }
    }

    return (bool) $taken;
}

/**
 * The orders these contacts got by a merge: the one answer to whether an
 * order came with a merge. An order moved by several merges keeps its
 * membership days only when each of them kept the membership, and none that
 * followed dropped it; one cancelled at a merge had no days to lose by it.
 *
 * @param int[] $contact_ids
 * @param int   $before only merge lines before this one, 0 for all of them
 * @param int   $steps  merges followed so far
 * @return array order id => day (Y-m-d of the merge), membership (whether the
 *               days it sold are in the contact's membership), dropped (when
 *               they are not, the day they fell away at the latest)
 */
function pg_contact_merged_orders(array $contact_ids, $before = 0, $steps = 0)
{
    $ids = implode(', ', array_unique(array_filter(array_map('intval', $contact_ids))));
    $orders = array();

    if (($ids === '') || ($steps >= 10) || !pg_audit_ready()) {
        return $orders;
    }

    $lines = db_items("SELECT id, entity_id, created_at, request_id, after_json FROM audit_log
        WHERE (entity_type = 'contact') AND (entity_id IN (" . $ids . ")) AND (action = 'merge')" . (($before > 0) ? " AND (id < '" . (int) $before . "')" : '') . "
            AND ((after_json LIKE '%\"merged_orders\"%') OR (after_json LIKE '%\"member_id\"%') OR (after_json LIKE '%\"expiration_date\"%'))
        ORDER BY id");
    $at = array();

    foreach (is_array($lines) ? $lines : array() as $line) {
        $after = json_decode((string) $line['after_json'], true);

        // A line of whoever had the contact's number before is not its own.
        if (!is_array($after) || (($steps === 0) && !pg_contact_since_holds($line['entity_id'], $line['created_at']))) {
            continue;
        }

        $merge = pg_contact_merge_membership_read($line, $after);

        // The orders an earlier merge brought to this contact.
        foreach ($merge['dropped'] ? ($at[(int) $line['entity_id']] ?? array()) : array() as $order_id) {
            if (!isset($merge['cancelled'][$order_id])) {
                $orders[$order_id] = array('membership' => false, 'dropped' => $merge['day']) + $orders[$order_id];
            }
        }

        if (!is_array($after['merged_orders'] ?? null)) {
            continue;
        }

        $several = strpos((string) ($after['merged_ids'] ?? ''), ',') !== false;
        $cards = array();

        if ($several) {
            foreach ((array) db_items("SELECT entity_id, before_json FROM audit_log WHERE (request_id = '" . e($line['request_id']) . "') AND (request_id <> '') AND (entity_type = 'contact') AND (action = 'delete')") as $row) {
                $cards[(int) $row['entity_id']] = (array) json_decode((string) $row['before_json'], true);
            }
        }

        $earlier = pg_contact_merged_orders(array_keys($after['merged_orders']), (int) $line['id'], $steps + 1);

        foreach ($after['merged_orders'] as $contact_id => $order_ids) {
            $stayed = pg_contact_merged_membership_stayed($after, $several ? ($cards[(int) $contact_id] ?? array()) : null, $contact_id);
            $dropped = pg_contact_orders_dropped($contact_id, array_diff((array) $order_ids, array_keys($earlier)), (int) $line['id']);

            foreach ((array) $order_ids as $order_id) {
                $at[(int) $line['entity_id']][] = (int) $order_id;
                $orders[(int) $order_id] = array(
                    'day'        => $merge['day'],
                    'membership' => ($stayed || isset($merge['cancelled'][(int) $order_id]))
                        && ($earlier[(int) $order_id]['membership'] ?? !isset($dropped[(int) $order_id])),
                    'dropped'    => $merge['day'],
                );
            }
        }
    }

    return $orders;
}

/**
 * How an order came to its contact by a merge.
 *
 * @param int $order_id
 * @return array|null null for an order that did not; else
 *                    pg_contact_merged_orders()'s, and local: a counter sale,
 *                    whose points and folder went to nobody. A site order's
 *                    went to its account, which no merge changes.
 */
function pg_order_came_with_merge($order_id)
{
    $order = db_item("SELECT contact_id, " . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . " FROM orders WHERE id = '" . (int) $order_id . "'");
    $merged = is_array($order) ? (pg_contact_merged_orders(array($order['contact_id']))[(int) $order_id] ?? null) : null;

    return ($merged === null) ? null : $merged + array('local' => ((string) $order['type'] === 'local'));
}

/**
 * Whether a line of an order that came with a merge opened after it: a line
 * that waited for its payment or its pre-order day gave what it sold to the
 * contact that stayed. One opened on the day of the merge cannot be told and
 * counts as opened before. Pure.
 *
 * @param array  $line access_from, NULL for a line that opened with its order
 * @param string $day  Y-m-d of the merge
 * @return bool
 */
function pg_order_merged_line_opened_after(array $line, $day)
{
    $from = (string) ($line['access_from'] ?? '');

    return ($from > (string) $day) && ($from < PG_ACCESS_WAITS_PERSON);
}

/**
 * The lines of an order that gave the contact it is at now what they sold.
 * Pure.
 *
 * @param array      $lines  rows with access_from
 * @param array|null $merged pg_order_came_with_merge(), null for an order
 *                           that gave it all
 * @return array
 */
function pg_order_merged_lines_given(array $lines, $merged)
{
    return ($merged === null) ? $lines : array_values(array_filter($lines, function ($line) use ($merged) {
        return pg_order_merged_line_opened_after($line, $merged['day']);
    }));
}

/**
 * The SQL condition on orders that leaves out the counter sales of these
 * contacts that gave the account nothing: by the sale's own line of the trail
 * (pg_order_rights_given_out_sql()), else those the contacts got by a merge,
 * but for one with a line that opened after it.
 *
 * @param int[]  $contact_ids
 * @param string $account     the account in SQL: a quoted id or a column
 * @return string ' AND …', '' for none
 */
function pg_order_merged_out_sql(array $contact_ids, $account)
{
    $days = array();
    $sales = pg_order_rights_given_sales($contact_ids);

    foreach (pg_schema_has('orders', 'type') ? pg_contact_merged_orders($contact_ids) : array() as $order_id => $merged) {
        if (!isset($sales[$order_id]['user_id'])) {
            $days[$merged['day']][] = $order_id;
        }
    }

    $sql = pg_order_rights_given_out_sql($sales, $account);

    foreach ($days as $day => $order_ids) {
        $sql .= " AND NOT ((orders.type <=> 'local') AND (orders.id IN (" . implode(', ', $order_ids) . "))"
            . (pg_schema_has('order_items', 'access_from') ? " AND NOT EXISTS (SELECT 1 FROM order_items AS opened_later
                WHERE (opened_later.order_id = orders.id) AND (opened_later.access_from > '" . e($day) . "') AND (opened_later.access_from < '" . PG_ACCESS_WAITS_PERSON . "'))" : '') . ")";
    }

    return $sql;
}
