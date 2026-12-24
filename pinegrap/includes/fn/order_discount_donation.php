<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order discount beside a donation: a donation is paid as it was given, so
 * the discount is worked out from the other lines and only they share it.
 * Orders placed before the site began to do so keep the earlier sharing.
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
 * The amounts of the lines an order discount is taken off: every line but the
 * donations. Pure.
 *
 * @param array $lines  key => ['amount' => int minor units, 'donation' => bool]
 * @return array  key => int, the donations left out
 */
function pg_order_discount_amounts($lines)
{
    $amounts = array();

    foreach ((array) $lines as $key => $line) {
        if (empty($line['donation'])) {
            $amounts[$key] = (int) ($line['amount'] ?? 0);
        }
    }

    return $amounts;
}

/**
 * An order discount shared over the lines by their amounts (pg_tax_spread()),
 * at most what they come to; a line marked 'donation' takes nothing. Pure.
 *
 * @param int   $discount  minor units
 * @param array $lines     key => ['amount' => int minor units, 'donation' => bool]
 * @param int   $step      the currency's smallest unit in hundredths (pg_tax_spread())
 * @return array  key => int, every line in the order given
 */
function pg_order_discount_shares($discount, $lines, $step = 1)
{
    $shares = array_fill_keys(array_keys((array) $lines), 0);
    $amounts = pg_order_discount_amounts($lines);
    $discount = min((int) $discount, array_sum($amounts));

    if ($discount <= 0) {
        return $shares;
    }

    return array_replace($shares, pg_tax_spread($discount, $amounts, $step));
}

/**
 * The order discount that takes the most off a cart, as
 * pg_offer_best_order_discount() gives it: the step of a stepped discount is
 * the one the whole cart has reached, the discount is of the lines that are
 * not donations. A cart of donations only gets none. Pure.
 *
 * @param array $candidates  offer_id, amount, percentage, tiers
 * @param int   $subtotal    the whole cart, minor units
 * @param int   $base        its lines that are not donations, minor units
 * @param int   $step        the cart currency's smallest unit in hundredths
 * @return array  array(offer id, discount), array(0, 0) for none
 */
function pg_order_discount_pick($candidates, $subtotal, $base, $step = 1)
{
    if ($base <= 0) {
        return array(0, 0);
    }

    foreach ($candidates as $key => $candidate) {
        $candidates[$key]['percentage'] = pg_offer_order_discount_percentage($candidate['tiers'], $subtotal, $candidate['percentage']);
        $candidates[$key]['tiers'] = array();
    }

    return pg_offer_best_order_discount($candidates, $base, $step);
}

/**
 * Whether an order's discount leaves its donations alone: a cart's always
 * does, a placed order's when it was placed after the moment the site began
 * to. A cart carries the date it was started in order_date, so the status is
 * asked before the date. Pure.
 *
 * @param string $status      orders.status
 * @param int    $order_date  orders.order_date
 * @param int    $since       pg_order_discount_donation_since(); 0 when not known
 * @return bool
 */
function pg_order_discount_spares_donations($status, $order_date, $since)
{
    if (((string) $status === 'incomplete') || ((int) $order_date <= 0)) {
        return true;
    }

    return ((int) $since > 0) && ((int) $order_date > (int) $since);
}

/**
 * The moment the site began to leave donations out of an order discount, kept
 * in one settings text. It is written the first time it is asked for, a
 * second back, so an order placed in the same second is after it.
 *
 * @return int  0 when it cannot be kept
 */
function pg_order_discount_donation_since()
{
    static $since = null;

    if ($since !== null) {
        return $since;
    }

    $since = (int) pg_config_text('order_discount_donation_since');

    if (($since <= 0) && pg_schema_has('config_text')) {
        $now = time() - 1;

        // Another request may have written it first; its moment then counts.
        $since = pg_config_text_claim('order_discount_donation_since', '', (string) $now)
            ? $now
            : (int) db_value("SELECT value FROM config_text WHERE name = 'order_discount_donation_since'");
    }

    return $since;
}

/**
 * An order's lines as its own discount shares them: the 'donation' marks are
 * taken off an order placed before the site began to spare donations.
 *
 * @param array $lines     key => ['amount' => int, 'donation' => bool, ...]
 * @param int   $order_id
 * @return array
 */
function pg_order_discount_order_lines($lines, $order_id)
{
    if (!array_filter(array_column((array) $lines, 'donation'))) {
        return $lines;
    }

    $order = db_item("SELECT status, order_date FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || pg_order_discount_spares_donations($order['status'] ?? '', $order['order_date'] ?? 0, pg_order_discount_donation_since())) {
        return $lines;
    }

    foreach ($lines as $key => $line) {
        $lines[$key]['donation'] = false;
    }

    return $lines;
}

/**
 * What the session cart's lines that are not donations come to, in minor
 * units: all of them, and those charged today (pg_order_line_charged_today()).
 *
 * @return array  all, today
 */
function pg_cart_discount_base()
{
    $base = array('all' => 0, 'today' => 0);

    // The guest view (pg_offer_guest_view()) has an empty cart.
    if (pg_offer_guest_view()) {
        return $base;
    }

    $clearcommerce = (ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $today = date('Y-m-d');

    foreach ((array) db_items("SELECT order_items.price, order_items.quantity, order_items.recurring_start_date,
            products.recurring, products.start, products.selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'" . pg_order_item_active_sql()) as $row) {
        if ($row['selection_type'] === 'donation') {
            continue;
        }

        $amount = $row['price'] * $row['quantity'];
        $base['all'] += $amount;

        if (pg_order_line_charged_today($row['recurring'], $row['recurring_start_date'], $row['start'], $today, $clearcommerce)) {
            $base['today'] += $amount;
        }
    }

    return $base;
}

/**
 * The lines of an order that are donations.
 *
 * @param int $order_id
 * @return array  order_items.id => true
 */
function pg_order_donation_items($order_id)
{
    $ids = array();

    foreach ((array) db_items("SELECT order_items.id
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "' AND products.selection_type = 'donation'") as $row) {
        $ids[(int) $row['id']] = true;
    }

    return $ids;
}

/**
 * Order lines with 'donation' set on those that are donations.
 *
 * @param array $lines     rows with order_item_id
 * @param int   $order_id
 * @return array
 */
function pg_order_mark_donations($lines, $order_id)
{
    $donations = pg_order_donation_items($order_id);

    foreach ($lines as $key => $line) {
        $lines[$key]['donation'] = isset($donations[(int) $line['order_item_id']]);
    }

    return $lines;
}
