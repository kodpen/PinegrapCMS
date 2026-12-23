<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account an order that sells private folder access needs: whether the
 * lines grant a folder and so open an account whatever the checkout page's
 * auto-registration switch says, the line a visitor who is not signed in
 * reads about it before paying, and, for an order that ended without an
 * account, the bell row and the order screen's notice that the access waits.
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
 * The folders the lines grant private access to, each once. A product that
 * grants private access without a folder only sets the buyer's start page and
 * counts for nothing; so does a line with no units left. Pure.
 *
 * @param array $lines rows: grant_private_access, private_folder, quantity
 *                     (optional: absent counts as held)
 * @return int[]
 */
function pg_order_access_folders(array $lines)
{
    $folders = array();

    foreach ($lines as $line) {
        $folder = (int) ($line['private_folder'] ?? 0);

        if (!empty($line['grant_private_access']) && ($folder > 0) && ((int) ($line['quantity'] ?? 1) > 0)) {
            $folders[$folder] = $folder;
        }
    }

    return array_values($folders);
}

/**
 * Whether an order opens an account (pg_order_auto_register()): the checkout
 * page's switch is on, or a line grants private access to a folder, which
 * nobody could open without one. Pure.
 *
 * @param mixed $switch the page's auto_registration
 * @param array $lines  the order's lines (pg_order_lines_sql())
 * @return bool
 */
function pg_order_access_opens_account($switch, array $lines)
{
    return !empty($switch) || (pg_order_access_folders($lines) !== array());
}

/**
 * Whether a completed order's folder access found nobody: a line grants a
 * folder and the order has no account to give it to. Pure.
 *
 * @param int|string $user_id the order's account, 0 or '' for none
 * @param array      $lines   the order's lines (pg_order_lines_sql())
 * @return bool
 */
function pg_order_access_waits($user_id, array $lines)
{
    return ((int) $user_id <= 0) && (pg_order_access_folders($lines) !== array());
}

/**
 * The line the checkout shows before payment, as an alert of the site's
 * page: to a visitor who is not signed in, while the cart holds a line that
 * grants a folder. '' otherwise.
 *
 * @param int  $order_id  the cart's order
 * @param bool $signed_in
 * @return string
 */
function pg_order_access_checkout_line($order_id, $signed_in)
{
    $order_id = (int) $order_id;

    if ($signed_in || ($order_id <= 0)) {
        return '';
    }

    $granting = (int) db_value(
        "SELECT COUNT(*)
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '$order_id')
            AND (products.grant_private_access = '1')
            AND (products.private_folder > 0)" . pg_order_item_active_sql());

    return ($granting > 0) ? pg_order_access_checkout_line_html() : '';
}

/**
 * The checkout line's markup.
 *
 * @return string
 */
function pg_order_access_checkout_line_html()
{
    return '<div class="alert alert-info pg-order-access-account" role="status">'
        . h(lang('An account will be opened for the e-mail address you enter, so that you can reach what you buy.'))
        . '</div>';
}

/**
 * Why an order's folder access waits: 'unproven' while the account with the
 * billing e-mail has not verified it, 'none' when the order simply has no
 * account. Pure.
 *
 * @param int      $found_user_id the account with the billing e-mail, 0 for none
 * @param int|null $verified_at   its user_email_verified_at, null without the column
 * @return string
 */
function pg_order_access_reason($found_user_id, $verified_at)
{
    return (((int) $found_user_id > 0) && ($verified_at !== null) && ((int) $verified_at <= 0)) ? 'unproven' : 'none';
}

/**
 * The folders of an order whose access still waits, and why. Read from the
 * order as it stands: a cancelled or incomplete order, a counter sale and
 * lines refunded in full wait for nothing, and a folder the account with the
 * billing e-mail was given since is left out.
 *
 * @param int $order_id
 * @return array folders (names by folder id), reason ('' when nothing waits),
 *               user_id (the account with the billing e-mail, 0 for none)
 */
function pg_order_access_waiting($order_id)
{
    $nothing = array('folders' => array(), 'reason' => '', 'user_id' => 0);
    $order_id = (int) $order_id;

    $order = db_item(
        "SELECT status, user_id, billing_email_address" . (pg_schema_has('orders', 'type') ? ", type" : ", '' AS type") . "
        FROM orders
        WHERE id = '$order_id'");

    if (!is_array($order)
        || ((int) $order['user_id'] > 0)
        || ((string) $order['type'] === 'local')
        || !in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return $nothing;
    }

    $folders = pg_order_access_folders(pg_order_folder_access_lines($order_id));

    if ($folders === array()) {
        return $nothing;
    }

    $account = null;

    if ((string) $order['billing_email_address'] !== '') {
        $account = db_item(
            "SELECT user_id" . (pg_user_email_verified_at_column() ? ", user_email_verified_at" : ", NULL AS user_email_verified_at") . "
            FROM user
            WHERE user_email = '" . e($order['billing_email_address']) . "'
            LIMIT 1");
    }

    $user_id = is_array($account) ? (int) $account['user_id'] : 0;

    $rows = db_items(
        "SELECT folder_id, folder_name
        FROM folder
        WHERE
            (folder_id IN (" . implode(', ', $folders) . "))
            AND NOT EXISTS (
                SELECT 1 FROM aclfolder
                WHERE
                    (aclfolder_user = '$user_id')
                    AND (aclfolder_folder = folder.folder_id)
                    AND (aclfolder_rights > 0))
        ORDER BY folder_name ASC");

    $names = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $names[(int) $row['folder_id']] = (string) $row['folder_name'];
    }

    if ($names === array()) {
        return $nothing;
    }

    return array(
        'folders' => $names,
        'reason' => pg_order_access_reason($user_id, is_array($account) ? $account['user_email_verified_at'] : null),
        'user_id' => $user_id,
    );
}

/**
 * The order screen's notice of access that waits: the folders, the reason
 * and what staff do about it.
 *
 * @param array $waiting pg_order_access_waiting()
 * @return string '' when nothing waits
 */
function pg_order_access_waiting_html(array $waiting)
{
    if (empty($waiting['folders'])) {
        return '';
    }

    $why = ($waiting['reason'] === 'unproven')
        ? lang('The account with the buyer\'s e-mail address has not verified it, so the order was not joined to it. Give the access by hand on the user\'s screen once you know the account is the buyer\'s.')
        : lang('The order has no account. Give the access by hand to the buyer\'s account.');

    return '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-folder-x" aria-hidden="true"></i>
                <div class="flex-grow-1 text-break">
                    <strong>' . h(lang('Folder access waits')) . '</strong> · ' . h(implode(', ', $waiting['folders'])) . '
                    <div class="small">' . h($why) . '</div>
                </div>
            </div>';
}

/**
 * The bell row of an order whose folder access waits, written by the request
 * that completed the order. None when the order screen would show no notice:
 * the account with the billing e-mail may already hold the folders.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return int|false the notification id, false for none
 */
function pg_order_access_notify($order_id, $order_number)
{
    if (pg_order_access_waiting($order_id)['folders'] === array()) {
        return false;
    }

    return create_notification(array(
        'action'   => 'access_waits',
        'type'     => 'warning',
        'title'    => (string) $order_number,
        'order_id' => (int) $order_id,
        'user'     => 'system',
    ));
}
