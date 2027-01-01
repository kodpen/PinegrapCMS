<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order cancelled before the site's update to 2026.11.0. That release's
 * cancellation ended the order's gift cards and took nothing else back: no
 * folder access and no membership days. So a restore has neither to give
 * again.
 *
 * Loaded by includes/fn/order_restore_said.php, which every restore loads,
 * not by functions.php.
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
 * Whether an order was cancelled before the update. An early test version of
 * 2026.11.0 took access back before it kept the time of the update, so the
 * first row of the audit trail, which began with that version, is asked too.
 * Pure.
 *
 * @param mixed $cancelled_at orders.cancelled_at; 0 or null for an order the
 *                            older release cancelled with its full refund,
 *                            which wrote no time
 * @param mixed $since        the config_text row session_install_since, the
 *                            time of the update or of the installation
 * @param mixed $trail        when the first row of the audit trail was
 *                            written, 0 for an empty trail
 * @return bool false where the time of the update is not kept
 */
function pg_order_cancelled_before_is($cancelled_at, $since, $trail)
{
    return ((int) $since > 0) && ((int) $cancelled_at < (int) $since)
        && (((int) $trail === 0) || ((int) $cancelled_at < (int) $trail));
}

/**
 * pg_order_cancelled_before_is() for a cancelled order.
 *
 * @param mixed $cancelled_at orders.cancelled_at
 * @return bool
 */
function pg_order_cancelled_before($cancelled_at)
{
    $since = (int) pg_config_text('session_install_since');

    // The trail is asked only for an order the time alone calls old.
    return pg_order_cancelled_before_is($cancelled_at, $since, 0)
        && pg_order_cancelled_before_is($cancelled_at, $since,
            pg_schema_has('audit_log') ? db_value("SELECT created_at FROM audit_log ORDER BY id LIMIT 1") : 0);
}

/**
 * What the restore of a cancelled order has to know of a cancellation made
 * before the update.
 *
 * @param int $order_id
 * @return array old (the order was cancelled before the update), access (it
 *               sold folder access or membership days, which its buyer kept)
 */
function pg_order_cancelled_before_read($order_id)
{
    $order = db_item("SELECT id, user_id, cancelled_at FROM orders WHERE id = '" . (int) $order_id . "' AND status = 'cancelled'");

    if (!is_array($order) || !pg_order_cancelled_before($order['cancelled_at'])) {
        return array('old' => false, 'access' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

    $folders = (pg_order_rights_user_id($order) > 0)
        ? array_filter(pg_order_folder_access_lines($order['id']), function ($line) {
            return ((int) $line['quantity'] > 0) && ((int) $line['private_folder'] > 0);
        })
        : array();

    return array('old' => true, 'access' => $folders || (pg_order_membership_sold($order['id']) !== null));
}

/**
 * What staff read of the access such an order sold. Pure but for lang().
 *
 * @param array $before pg_order_cancelled_before_read()
 * @return string plain text, '' when there is nothing to say
 */
function pg_order_cancelled_before_access_text(array $before)
{
    return empty($before['access']) ? ''
        : lang('This order was cancelled before the site was updated, and the customer kept the access and the membership days it sold. They are not given a second time. If you took them back by hand, give them by hand.');
}
