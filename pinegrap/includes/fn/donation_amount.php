<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amount a giver types for a donation: read, or refused with a reason,
 * the same way on the order form, the cart and express order. And the
 * payment schedule of a product already in the cart, which a second add of
 * the same product must not overwrite.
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
 * The most one donation line may hold, in minor units: half of what an order
 * holds (pg_order_amount_max()), which leaves the total room for the rest of
 * the order; ten million (in a currency of two decimals) while a column of
 * an order is still a signed INT.
 *
 * @return int
 */
function pg_donation_amount_max()
{
    $most = pg_order_amount_max();

    return ($most > PG_PRODUCT_PRICE_MAX) ? (int) ($most / 2) : 1000000000;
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

    // Typed in the currency the visitor sees.
    $fraction = pg_money_decimals_refusal(lang('Amount'), $typed, defined('VISITOR_CURRENCY_CODE') ? VISITOR_CURRENCY_CODE : '');

    if ($fraction !== '') {
        return $fraction;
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

/**
 * Whether two payment schedules of one product differ. A first payment day
 * that has passed counts as today, so a cart left overnight takes a second
 * gift of the same schedule.
 *
 * @param array  $held   recurring_payment_period, recurring_number_of_payments,
 *                       recurring_start_date of the line in the cart
 * @param array  $asked  the same keys of the one being added
 * @param string $today  Y-m-d
 * @return bool
 */
function pg_recurring_schedule_differs($held, $asked, $today)
{
    if ((string) ($held['recurring_payment_period'] ?? '') !== (string) ($asked['recurring_payment_period'] ?? '')) {
        return true;
    }

    if ((int) ($held['recurring_number_of_payments'] ?? 0) !== (int) ($asked['recurring_number_of_payments'] ?? 0)) {
        return true;
    }

    return max($today, (string) ($held['recurring_start_date'] ?? '')) !== max($today, (string) ($asked['recurring_start_date'] ?? ''));
}

/**
 * Whether the cart holds this product with another payment schedule.
 * add_order_item() puts a second add on the same line, which has room for
 * one schedule. A product with a recipient is left out: another recipient
 * is another line.
 *
 * @param int   $product_id
 * @param array $asked  as in pg_recurring_schedule_differs()
 * @return bool
 */
function pg_recurring_schedule_clashes($product_id, $asked)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if ($order_id <= 0) {
        return false;
    }

    $held = db_item("SELECT recurring_payment_period, recurring_number_of_payments, recurring_start_date
        FROM order_items
        WHERE (order_id = '" . $order_id . "')
            AND (product_id = '" . (int) $product_id . "')
            AND (ship_to_id = '0')
            AND (recurring_payment_period <> '')
            AND (added_by_offer = '0')" . pg_order_item_active_sql() . "
        ORDER BY id
        LIMIT 1");

    return is_array($held) && pg_recurring_schedule_differs($held, $asked, date('Y-m-d'));
}
