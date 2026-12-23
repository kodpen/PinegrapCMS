<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A guest's cart at the sign-in (connect_user_to_order.php): whether it joins
 * the account.
 *
 * Loaded by connect_user_to_order.php.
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
 * Whether a sign-in binds the session's order to the account: only an order
 * without an account. A contact alone is the guest's own, made by the billing
 * step for the details typed there, and gives way to the account's, as at
 * the next cart change (initialize_order()). Pure.
 *
 * @param array|null $order orders row: user_id, contact_id
 * @return bool
 */
function pg_order_joins_at_sign_in($order)
{
    return is_array($order) && ((int) ($order['user_id'] ?? 0) === 0);
}
