<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What orders.opt_in, may the shop write marketing mail to the buyer, says:
 * the answer of a checkout's e-mail box, and what stands on an order whose
 * buyer was at no checkout: an order that follows another and
 * a renewal carry the first order's answer, a counter sale says no. Also the
 * reads and writes with which the update step puts earlier orders right
 * (2026.11.0, upgrade_2026_11_0_order_opt_in()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');

/**
 * What a checkout's e-mail box says on the order: yes for a buyer who is
 * subscribed already and is shown no box, or who ticked it. Pure.
 *
 * @param mixed $box    pg_consent_checkout_box(), as the page posted it
 * @param mixed $ticked '1' when the box was ticked
 * @return int 0 or 1
 */
function pg_order_opt_in_answered($box, $ticked)
{
    return (($box == 'false') || ($ticked == '1')) ? 1 : 0;
}

/**
 * An order whose checkout has no page that asks: it says what the billing page
 * writes when it shows no box, not the 1 a cart starts with. Only the order's
 * column is written, no answer of the contact.
 *
 * @param int $order_id
 * @param int $contact_id the signed-in buyer's own contact, 0 for a guest
 * @return void
 */
function pg_order_opt_in_unasked_write($order_id, $contact_id)
{
    $subscribed = ((int) $contact_id > 0) && ((int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $contact_id . "'") !== 0);

    db("UPDATE orders SET opt_in = '" . pg_order_opt_in_answered(pg_consent_checkout_box($subscribed), '') . "' WHERE id = '" . (int) $order_id . "'");
}

/**
 * What an order made from another one says: the first order's answer, and no
 * where the buyer's address has refused since.
 *
 * @param mixed  $first_answer the first order's opt_in
 * @param string $address      the new order's e-mail address
 * @return int 0 or 1
 */
function pg_order_opt_in_carried($first_answer, $address)
{
    return (((int) $first_answer === 1) && !pg_marketing_address_refused((string) $address)) ? 1 : 0;
}

/**
 * Counter sales that say yes, set to no.
 *
 * @param int $after orders above this id
 * @param int $to    up to this one
 * @return int how many were changed
 */
function pg_order_opt_in_counter_repair($after, $to)
{
    db("UPDATE orders SET opt_in = 0
        WHERE (id > '" . (int) $after . "') AND (id <= '" . (int) $to . "') AND (type = 'local') AND (opt_in = 1)");

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * The orders made from another one that say yes, with the first order's
 * answer. One whose first order is gone is left out.
 *
 * @param string $link  'follow' an exchange or an order sent again, read by
 *                      its own id; 'renewal' read by the id of its event
 * @param int    $after
 * @param int    $to
 * @return array[] id, address, first
 */
function pg_order_opt_in_made_from($link, $after, $to)
{
    $rows = ($link === 'renewal')
        ? db_items("SELECT orders.id, orders.billing_email_address AS address, first_order.opt_in AS first
            FROM subscription_events
            INNER JOIN subscriptions ON subscriptions.id = subscription_events.subscription_id
            INNER JOIN orders ON orders.id = subscription_events.order_id
            INNER JOIN orders AS first_order ON first_order.id = subscriptions.order_id
            WHERE (subscription_events.id > '" . (int) $after . "') AND (subscription_events.id <= '" . (int) $to . "')
                AND (subscription_events.kind = 'renewed') AND (subscription_events.order_id > 0)
                AND (orders.opt_in = 1) AND (orders.id <> first_order.id)")
        : db_items("SELECT orders.id, orders.billing_email_address AS address, first_order.opt_in AS first
            FROM orders
            INNER JOIN orders AS first_order ON first_order.id = orders.follows_order_id
            WHERE (orders.id > '" . (int) $after . "') AND (orders.id <= '" . (int) $to . "')
                AND (orders.follows_order_id > 0) AND (orders.opt_in = 1)");

    return is_array($rows) ? $rows : array();
}

/**
 * Those of them that must say no, set to it. It only ever turns a yes into a
 * no, so a second run over the same orders finds nothing.
 *
 * @param string $link  pg_order_opt_in_made_from()
 * @param int    $after
 * @param int    $to
 * @param bool   $ask   also ask whether the address refused; false takes over
 *                      the first order's no alone
 * @return int how many were changed
 */
function pg_order_opt_in_made_from_repair($link, $after, $to, $ask)
{
    $no = array();
    $carried = array();

    foreach (pg_order_opt_in_made_from($link, $after, $to) as $row) {
        if ((int) $row['first'] !== 1) {
            $no[] = (int) $row['id'];
        } elseif ($ask) {
            // A subscriber's renewals share one address.
            $address = (string) $row['address'];
            $carried[$address] = $carried[$address] ?? pg_order_opt_in_carried(1, $address);

            if ($carried[$address] === 0) {
                $no[] = (int) $row['id'];
            }
        }
    }

    if (!$no) {
        return 0;
    }

    db("UPDATE orders SET opt_in = 0 WHERE (id IN (" . implode(', ', $no) . ")) AND (opt_in = 1)");

    return max(0, (int) mysqli_affected_rows(db::$con));
}
