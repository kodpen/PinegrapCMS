<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amount a giver types for a donation: read, or refused with a reason,
 * the same way on the order form, the cart and express order.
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
 * The most one donation line may hold, in minor units: order_items.price and
 * the order's totals are signed INT columns, which cut a larger figure to
 * 21,474,836.47 without an error. A round ten million (in a currency of two decimals) leaves the total room for the
 * rest of the order.
 *
 * @return int
 */
function pg_donation_amount_max()
{
    return 1000000000;
}

/**
 * Whether a typed amount holds no figure at all ("abc", "-"). A blank box is
 * not one: nothing was typed.
 *
 * @param mixed $typed
 * @return bool
 */
function pg_donation_amount_unreadable($typed)
{
    $typed = is_scalar($typed) ? trim((string) $typed) : '';

    return ($typed !== '') && (preg_match('/[0-9]/', $typed) !== 1);
}

/**
 * Why a typed donation amount cannot be taken, or '' when it can.
 *
 * @param mixed     $typed  the box as typed
 * @param int|float $minor  the amount read from it, in minor units
 * @param int       $held   minor units the line already holds, when the
 *                          amount is added to them
 * @return string
 */
function pg_donation_amount_refusal($typed, $minor, $held = 0)
{
    $typed = is_scalar($typed) ? trim((string) $typed) : '';

    if (($typed === '') || pg_donation_amount_unreadable($typed)) {
        return lang('Please enter an amount.');
    }

    // Judged before the conversion to an integer: a figure of twenty digits
    // comes out of it as anything, 0 included.
    if (abs(pg_parse_amount($typed)) * 100 > PHP_INT_MAX / 2) {
        return lang('The amount is too large.');
    }

    if ($minor <= 0) {
        return lang('The amount must be greater than 0.');
    }

    if (($minor + max(0, (int) $held)) > pg_donation_amount_max()) {
        return lang('The amount is too large.');
    }

    return '';
}

/**
 * The amount the visitor's cart already holds for a donation product, which
 * add_order_item() adds a new one to. A line an offer wrote or one saved for
 * later is left alone by it.
 *
 * @param int $product_id
 * @return int minor units
 */
function pg_donation_amount_in_cart($product_id)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if ($order_id <= 0) {
        return 0;
    }

    return (int) db_value("SELECT MAX(price) FROM order_items
        WHERE (order_id = '" . $order_id . "')
            AND (product_id = '" . (int) $product_id . "')
            AND (added_by_offer = '0')" . pg_order_item_active_sql());
}
