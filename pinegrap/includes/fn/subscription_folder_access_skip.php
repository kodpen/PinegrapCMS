<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The private folder access of a subscription that skips a delivery. A product
 * without an Access duration gives its folder for the periods paid for, so a
 * skip writes the day left out as the last day of the access: it ends by
 * itself, whether a job runs or not, and the next paid renewal opens it again
 * without an end as every order does. A skip taken back takes the day off.
 * What something else the buyer bought gives stays
 * (pg_order_folder_access_profile_ended()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_change.php');

/**
 * Brings the folders of a subscription in line with the skip just written or
 * taken back, called by the write of that event. The folder of a product the
 * subscription left is not its own any more.
 *
 * @param int $id
 * @return int the folders whose last day changed
 */
function pg_subscription_folder_access_skip_written($id)
{
    $id = (int) $id;
    $row = db_item(pg_subscription_folder_access_sql("s.id = '" . $id . "'"));

    if (!is_array($row)) {
        return 0;
    }

    $skipped = (pg_subscription_skip_left_out($row) !== '');
    $back = $skipped ? null : pg_subscription_skip_detail_parts((string) $row['skip_last_kind'], (string) $row['skip_last_detail']);

    if (!$skipped && ($back === null)) {
        return 0;
    }

    $charged = pg_subscription_folder_access_charged(array($id))[$id] ?? array();
    $own = array_diff(
        array_merge(array((int) $row['order_id']), array_map('intval', array_column($charged, 'order_id'))),
        array_keys(pg_subscription_folder_access_left($row, $charged)));
    $changed = 0;

    foreach ($own ? pg_subscription_folder_access_gave($row, $own) : array() as $given) {
        $changed += (int) ($skipped
            ? pg_order_folder_access_profile_ended($given['user_id'], $given['folder'], $given['order']['id'])
            : pg_subscription_folder_access_skip_lifted($given['user_id'], $given['folder'], $back['date']));
    }

    return $changed;
}

/**
 * Opens the folders again when the payment after a skipped delivery is
 * recorded without an order, which would have opened them. A product it was
 * charged for the first time gave nothing yet.
 *
 * @param int $id
 * @param int $event_id the renewed event
 * @return int the folders opened
 */
function pg_subscription_folder_access_skip_paid($id, $event_id)
{
    $id = (int) $id;
    $before = pg_subscription_folder_access_before($id, $event_id);
    $skipped = pg_subscription_skip_detail_parts((string) ($before['kind'] ?? ''), (string) ($before['detail'] ?? ''));

    if (!$skipped || ((string) $before['kind'] !== 'skipped')) {
        return 0;
    }

    $row = db_item(pg_subscription_folder_access_sql("s.id = '" . $id . "'"));
    $charged = pg_subscription_folder_access_charged(array($id))[$id] ?? array();
    $last = end($charged) ?: array('order_id' => $row['order_id'] ?? 0, 'product_id' => $row['first_product_id'] ?? 0);

    if (!is_array($row) || ((int) $last['product_id'] !== (int) db_value("SELECT product_id FROM subscriptions WHERE id = '" . $id . "'"))) {
        return 0;
    }

    $opened = 0;

    foreach (pg_subscription_folder_access_gave($row, array((int) $last['order_id'])) as $given) {
        $opened += (int) pg_subscription_folder_access_skip_lifted($given['user_id'], $given['folder'], $skipped['date']);
    }

    return $opened;
}

/**
 * Takes the end off an access a skip gave one, as the line gives the folder
 * for as long as the subscription runs again. An access that ends sooner was
 * ended by the shop, and one without rights was closed by it: both stay.
 *
 * @param int    $user_id
 * @param int    $folder
 * @param string $day     Y-m-d, the day that was left out
 * @return bool
 */
function pg_subscription_folder_access_skip_lifted($user_id, $folder, $day)
{
    return pg_order_access_in_turn('folder', (int) $user_id, function () use ($user_id, $folder, $day) {
        $until = (string) db_value("SELECT expiration_date FROM aclfolder
            WHERE (aclfolder_user = '" . (int) $user_id . "') AND (aclfolder_folder = '" . (int) $folder . "') AND (aclfolder_rights = '1')");

        if (($until === '') || ($until === '0000-00-00') || ($until < (string) $day)) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_right_write.php');

        return pg_folder_right_write($user_id, $folder, 1);
    });
}

/**
 * The last day a skip of their next deliveries would give these customers'
 * folders, for those whose subscription gives the folder without days. Writes
 * nothing. Only a folder something else was bought for is worked out line by
 * line, so the number of queries does not grow with the rows that have no such
 * purchase.
 *
 * @param array[] $asked    by subscription id: user, folder and day (Y-m-d,
 *                          the delivery left out)
 * @param bool    $together whether all of them are skipped at once
 * @return string[] by subscription id, Y-m-d; one that closes nothing, as its
 *                  product gives days or something else gives the folder
 *                  without an end, is not in it
 */
function pg_subscription_folder_access_skip_until(array $asked, $together = false)
{
    if (!$asked) {
        return array();
    }

    $ids = array_map('intval', array_keys($asked));
    $users = implode(', ', array_unique(array_map('intval', array_column($asked, 'user'))));
    $folders = implode(', ', array_unique(array_map('intval', array_column($asked, 'folder'))));
    $charged = pg_subscription_folder_access_charged($ids);
    $orders = array();

    // The order lines that are a subscription's own.
    foreach ((array) db_items(pg_subscription_folder_access_sql('s.id IN (' . implode(', ', $ids) . ')')) as $row) {
        $id = (int) $row['id'];
        $left = pg_subscription_folder_access_left($row, $charged[$id] ?? array());

        foreach (array_merge(array((int) $row['order_id']), array_map('intval', array_column($charged[$id] ?? array(), 'order_id'))) as $order_id) {
            $orders[$order_id][] = array('id' => $id, 'item' => ($order_id === (int) $row['order_id']) ? (int) $row['order_item_id'] : 0, 'left' => isset($left[$order_id]));
        }
    }

    $own = array();
    $besides = array();
    $sold = "order_items.id, order_items.order_id, products.private_folder, products.private_days
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id";
    $gives = "(orders.status NOT IN ('incomplete', 'cancelled')) AND (products.grant_private_access = '1') AND (products.private_folder IN (" . $folders . "))";

    // A counter sale is its contact's.
    foreach (array_merge(
        (array) db_items("SELECT orders.user_id, " . $sold . " WHERE (orders.user_id IN (" . $users . ")) AND " . $gives),
        pg_schema_has('orders', 'type') ? (array) db_items("SELECT user.user_id, " . $sold . "
            INNER JOIN user ON (user.user_contact = orders.contact_id) AND (user.user_contact > 0)
            WHERE (user.user_id IN (" . $users . ")) AND (orders.type = 'local') AND " . $gives) : array()) as $line) {
        $key = (int) $line['user_id'] . '-' . (int) $line['private_folder'];
        $of = 0;

        foreach ($orders[(int) $line['order_id']] ?? array() as $order) {
            if (($order['item'] === 0) || ($order['item'] === (int) $line['id'])) {
                $of = $order['id'];

                if (!$order['left'] && ((int) $line['private_days'] <= 0)) {
                    $own[$of][(int) $line['id']] = true;
                }
            }
        }

        $besides[$key][$of] = true;
    }

    $until = array();

    foreach ($asked as $id => $one) {
        if (empty($own[$id])) {
            continue;
        }

        $last = (string) $one['day'];

        if (array_diff_key($besides[(int) $one['user'] . '-' . (int) $one['folder']] ?? array(), array((int) $id => true))) {
            $ends = array_fill_keys(array_keys($own[$id]), (string) $one['day']);

            foreach ($together ? $asked : array() as $other_id => $other) {
                $ends += array_fill_keys(array_keys($own[$other_id] ?? array()), (string) $other['day']);
            }

            $last = pg_order_folder_access_bought_until(array_map(function ($line) use ($ends) {
                return isset($ends[(int) $line['order_item_id']]) ? array('until' => $ends[(int) $line['order_item_id']]) + $line : $line;
            }, pg_order_folder_access_bought_lines($one['user'], $one['folder'])));
        }

        if (!in_array($last, array('', '0000-00-00'), true)) {
            $until[$id] = $last;
        }
    }

    return $until;
}

/**
 * What a customer reads on a private page or file while a delivery of their
 * subscription is skipped and its folder is closed: why, since when, and with
 * which payment it opens again.
 *
 * @param int[]  $folders the folder and those above it
 * @param int    $user_id
 * @param string $until   the last day the customer's rights on them gave, Y-m-d
 * @return string HTML, '' when no skip closed it, or its next payment does not
 *                open it
 */
function pg_subscription_folder_access_skip_told(array $folders, $user_id, $until)
{
    if (!$folders || ((int) $user_id <= 0) || !pg_subscriptions_ready()) {
        return '';
    }

    $today = date('Y-m-d');

    foreach ((array) db_items("SELECT s.id, s.status, s.next_charge_at, " . pg_subscription_skip_last_sql() . "
        FROM subscriptions AS s
        INNER JOIN products ON products.id = s.product_id
        WHERE (s.user_id = '" . (int) $user_id . "') AND (s.status IN ('active', 'past_due', 'paused'))
            AND (products.grant_private_access = '1') AND (products.private_days = '0')
            AND (products.private_folder IN (" . implode(', ', array_map('intval', $folders)) . "))
        ORDER BY s.next_charge_at ASC, s.id ASC") as $row) {
        $skipped = pg_subscription_skip_left_out($row);

        // A later end is another purchase's.
        if (($skipped === '') || ($skipped >= $today) || ($skipped !== (string) $until)) {
            continue;
        }

        $next = date('Y-m-d', (int) $row['next_charge_at']);
        $day = function ($date) {
            return prepare_form_data_for_output($date, 'date', false);
        };

        return h((((string) $row['status'] === 'active') && ($next >= $today))
            ? lang(array('string' => 'Your access to this page ended on {var:1}, as a delivery of your subscription was skipped. It opens again with the next payment, on {var:2}.', 'vars' => array($day($skipped), $day($next))))
            : lang(array('string' => 'Your access to this page ended on {var:1}, as a delivery of your subscription was skipped. It opens again with the next payment.', 'vars' => array($day($skipped)))));
    }

    return '';
}
