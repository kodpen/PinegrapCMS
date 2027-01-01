<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which account a counter sale gave its reward points and folder access to.
 * The sale knows its customer's contact, and the contact may get an account
 * only later: what the sale gave to nobody is not that account's to lose. A
 * cancellation, a refund and a restore read it here.
 *
 * The audit trail knows it: a line on the order (rights_given) names the
 * account, 0 for nobody, written at the sale and again, with its order lines,
 * for what waited for its payment or its pre-order day and opened later. A
 * sale without such a line (an older one, or past the trail's years) is not
 * known here; its rights count as those of the account its contact has now.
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

/**
 * Writes down whom a counter sale gave its rights to. Any other order's go to
 * its own user_id, which needs no line.
 *
 * @param array      $order   id, type, order_number
 * @param int        $user_id the account, 0 for nobody
 * @param int[]|null $items   the order lines that opened now, null at the
 *                            sale itself
 * @return bool whether a line was written
 */
function pg_order_rights_given_record(array $order, $user_id, $items = null)
{
    if (((string) ($order['type'] ?? '') !== 'local') || ($items === array())) {
        return false;
    }

    $given = array('rights_user_id' => max(0, (int) $user_id))
        + (($items === null) ? array() : array('rights_lines' => implode(',', array_map('intval', $items))));

    return pg_audit('rights_given', 'order', (int) $order['id'], array(), $given, (string) ($order['order_number'] ?? ''));
}

/**
 * What an order's lines of the trail say, oldest first. Pure.
 *
 * @param string[] $lines after_json of each
 * @return array user_id (whom the sale gave to, null when it does not say),
 *               lines (order item id => account, of those opened later)
 */
function pg_order_rights_given_read(array $lines)
{
    $given = array('user_id' => null, 'lines' => array());

    foreach ($lines as $json) {
        $line = json_decode((string) $json, true);

        if (!is_array($line) || !isset($line['rights_user_id'])) {
            continue;
        }

        if (!isset($line['rights_lines'])) {
            $given = array('user_id' => (int) $line['rights_user_id'], 'lines' => array());
            continue;
        }

        foreach (explode(',', (string) $line['rights_lines']) as $item_id) {
            $given['lines'][(int) $item_id] = (int) $line['rights_user_id'];
        }
    }

    return $given;
}

/**
 * Whom an order gave its rights to, as the trail has it.
 *
 * @param int $order_id
 * @return array pg_order_rights_given_read(); nothing known for an order that
 *               is no counter sale
 */
function pg_order_rights_given($order_id)
{
    $lines = (pg_audit_ready() && pg_schema_has('orders', 'type')) ? db_values(
        "SELECT audit_log.after_json FROM audit_log INNER JOIN orders ON orders.id = audit_log.entity_id
        WHERE (audit_log.entity_type = 'order') AND (audit_log.entity_id = '" . (int) $order_id . "') AND (audit_log.action = 'rights_given')
            AND (orders.type = 'local')
        ORDER BY audit_log.id") : array();

    return pg_order_rights_given_read(is_array($lines) ? $lines : array());
}

/**
 * The same of every counter sale of these contacts that has such a line.
 *
 * @param int[] $contact_ids
 * @return array order id => pg_order_rights_given_read()
 */
function pg_order_rights_given_sales(array $contact_ids)
{
    $ids = implode(', ', array_unique(array_filter(array_map('intval', $contact_ids))));
    $lines = array();

    if (($ids === '') || !pg_audit_ready() || !pg_schema_has('orders', 'type')) {
        return array();
    }

    $rows = db_items(
        "SELECT orders.id, audit_log.after_json FROM orders
        INNER JOIN audit_log ON (audit_log.entity_type = 'order') AND (audit_log.entity_id = orders.id) AND (audit_log.action = 'rights_given')
        WHERE (orders.type = 'local') AND (orders.contact_id IN (" . $ids . "))
        ORDER BY audit_log.id");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $lines[(int) $row['id']][] = $row['after_json'];
    }

    return array_map('pg_order_rights_given_read', $lines);
}

/**
 * The account an order gave its reward points to, all of them at the sale.
 *
 * @param array $order id, and what pg_order_rights_user_id() reads
 * @return int 0 for nobody
 */
function pg_order_given_user_id(array $order)
{
    return pg_order_rights_given($order['id'] ?? 0)['user_id'] ?? pg_order_rights_user_id($order);
}

/**
 * Whom a line gave its folder access to. Pure.
 *
 * @param array $line  order_item_id, access_from (NULL for a line that opened
 *                     with its order)
 * @param array $given pg_order_rights_given()
 * @return int|null 0 for nobody, null when it is not known: a line that
 *                  opened later and has no line of the trail of its own
 */
function pg_order_line_given_user_id(array $line, array $given)
{
    $item_id = (int) $line['order_item_id'];

    if (isset($given['lines'][$item_id])) {
        return $given['lines'][$item_id];
    }

    return ((string) ($line['access_from'] ?? '') === '') ? $given['user_id'] : null;
}

/**
 * The lines of an order that gave an account their folder access, each with
 * that account. Where the trail does not say it the rule of a contact merge
 * is asked (pg_order_came_with_merge()).
 *
 * @param int   $order_id
 * @param array $lines    rows with order_item_id and access_from
 * @return array the rows with given_user_id, null for the account the order's
 *               rights belong to now; without those given to nobody
 */
function pg_order_lines_given($order_id, array $lines)
{
    $given = pg_order_rights_given($order_id);
    $merged = false;
    $kept = array();

    foreach ($lines as $line) {
        $user_id = pg_order_line_given_user_id($line, $given);

        if ($user_id === null) {
            $merged = ($merged === false) ? pg_order_came_with_merge($order_id) : $merged;

            if (!pg_order_merged_lines_given(array($line), !empty($merged['local']) ? $merged : null)) {
                continue;
            }
        }

        if ($user_id !== 0) {
            $kept[] = $line + array('given_user_id' => $user_id);
        }
    }

    return $kept;
}

/**
 * These lines by the account that was given their access. Pure.
 *
 * @param array $lines   pg_order_folder_access_lines()
 * @param int   $user_id pg_order_rights_user_id(), for a line that names none
 * @return array account => lines; without the lines of nobody
 */
function pg_order_lines_by_account(array $lines, $user_id)
{
    $accounts = array();

    foreach ($lines as $line) {
        $account = (int) ($line['given_user_id'] ?? $user_id);

        if ($account > 0) {
            $accounts[$account][] = $line;
        }
    }

    return $accounts;
}

/**
 * The SQL condition on orders that leaves out the counter sales which, by
 * their lines of the trail, gave the account nothing.
 *
 * @param array  $sales   pg_order_rights_given_sales()
 * @param string $account the account in SQL: a quoted id or a column
 * @return string ' AND …', '' for none
 */
function pg_order_rights_given_out_sql(array $sales, $account)
{
    $groups = array();

    foreach ($sales as $order_id => $given) {
        if ($given['user_id'] === null) {
            continue;
        }

        $accounts = array_unique(array_filter(array_merge(array($given['user_id']), array_values($given['lines']))));
        sort($accounts);
        $groups[implode(', ', $accounts)][] = (int) $order_id;
    }

    $sql = '';

    foreach ($groups as $accounts => $order_ids) {
        $sql .= " AND NOT ((orders.id IN (" . implode(', ', $order_ids) . "))"
            . (((string) $accounts !== '') ? " AND (" . $account . " NOT IN (" . $accounts . "))" : '') . ")";
    }

    return $sql;
}
