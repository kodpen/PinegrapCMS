<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A subscription kept in another currency than the store's base: a market's
 * order, or one made before the store changed its base currency. The
 * product's price is in the base currency and is never read for it; its net
 * price is the one it was sold at. What moves is the tax: today's rate on
 * that net price, in the subscription's own currency, so no exchange rate is
 * needed. pg_subscription_price_today() (includes/fn/subscription_renewal.php)
 * answers with that net price in place of the product's, and the amount, its
 * notice and its charge are then counted as for any other subscription.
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
 * What a subscription in another currency is charged today: the tax rate
 * given, on its own net unit price in its own currency. The net is the one
 * its latest notice was made with; without a notice, the one of the line
 * whose total is the amount charged: the first order's, else the last
 * renewal's (its price moved while the store was still in this currency),
 * else taken out of the amount at the first line's rate. Where the first
 * order's prices hold their tax, the price kept in place of the net is the
 * one with it: a line sold without tax gets the shop's own rate back on.
 * Pure.
 *
 * @param array      $row     the subscriptions row (amount, currency)
 * @param array      $today   pg_subscription_price_today()'s answer: rate,
 *                            include_tax and own_rate, vat with free_rate
 *                            and taxed_rate
 * @param array      $line    the first order's line (price, quantity,
 *                            tax_total, tax_rate when stored, include_tax)
 * @param array|null $last    pg_subscription_renewal_last_line()
 * @param array      $notices pg_subscription_price_notices(), latest first
 * @return array $today with price (net, minor units of the subscription's
 *               currency), step (its smallest unit), currency, told (the
 *               amount told last, null for none) and, until a notice was
 *               written, held (the line that makes up the amount charged)
 */
function pg_subscription_own_today($row, array $today, $line, $last, array $notices)
{
    $currency = pg_order_currency_code($row['currency'] ?? '');
    $own = array('currency' => $currency, 'step' => pg_currency_minor_step($currency), 'told' => null) + $today;

    foreach ($notices as $notice) {
        $parts = pg_subscription_notice_parts($notice['detail'] ?? '');

        if (($parts['currency'] === $currency) && ($parts['net'] > 0)) {
            return array('price' => (string) $parts['net'], 'told' => (int) $notice['amount']) + $own;
        }
    }

    $amount = (int) ($row['amount'] ?? 0);
    $include = $today['include_tax'] ?? 0;
    $held = null;

    foreach (array($line, $last) as $found) {
        if (is_array($found) && ((int) round((float) $found['price']) * max(1, (int) $found['quantity']) + pg_order_tax_added($include, round((float) $found['tax_total'])) === $amount)) {
            $held = $found;
            break;
        }
    }

    if ($held === null) {
        $quantity = max(1, (int) $line['quantity']);
        $rate = pg_subscription_renewal_line_rate($line, array('subtotal' => (int) round((float) $line['price']) * $quantity, 'tax' => (int) round((float) $line['tax_total'])));
        $price = $include ? intdiv($amount, $quantity) : min((int) round($amount / (1 + $rate / 100) / $quantity), intdiv($amount, $quantity));
        $held = array('price' => $price, 'quantity' => $quantity, 'tax_total' => $include ? pg_tax_inside($amount, $rate, $own['step']) : $amount - $price * $quantity, 'tax_rate' => $rate, 'include_tax' => $include);
    }

    $price = $held['price'];

    if ($include && ((int) round((float) $held['tax_total']) === 0) && (($today['own_rate'] ?? 0) > 0)) {
        $price = (int) $price + (int) pg_round_to_step(pg_tax_apply_rate((int) $price, $today['own_rate']), $own['step']);
    }

    return array('price' => (string) $price, 'held' => $held) + $own;
}

/**
 * The price notices a subscription can be charged by: in the store's base
 * currency all of them, in another only those written in that currency. One
 * without a currency may hold the product's base figure. Pure but for the
 * default base.
 *
 * @param array       $row     the subscriptions row (currency)
 * @param array       $notices rows with detail
 * @param string|null $base    BASE_CURRENCY_CODE when omitted
 * @return array list, the order kept
 */
function pg_subscription_own_notices($row, array $notices, $base = null)
{
    if (pg_subscription_price_comparable($row, $base)) {
        return $notices;
    }

    $currency = pg_order_currency_code($row['currency'] ?? '');

    return array_values(array_filter($notices, function ($notice) use ($currency) {
        return pg_subscription_notice_parts($notice['detail'] ?? '')['currency'] === $currency;
    }));
}

/**
 * The detail a price_notice event is written with: its date, the VAT id's
 * reason, and for a subscription in another currency than the store's its
 * currency and net unit price. Pure.
 *
 * @param string     $date   Y-m-d
 * @param string     $reason pg_subscription_notice_reason()
 * @param array|null $today  pg_subscription_price_today()
 * @return string read back by pg_subscription_notice_parts()
 */
function pg_subscription_notice_detail($date, $reason, $today)
{
    $own = isset($today['currency'])
        ? $today['currency'] . ' ' . (int) pg_round_to_step((int) round((float) $today['price']), (int) $today['step'])
        : '';

    return implode(' ', array_filter(array((string) $date, (string) $reason, $own), 'strlen'));
}

/**
 * A renewal's figures with the unit price, and so the net and the tax, in
 * whole units of its money: half a yen cannot be written. The total stays,
 * and the price never takes more than it holds. An amount that is itself in
 * fractions, charged before amounts were whole, keeps its own figures. Pure.
 *
 * @param array $figures pg_subscription_renewal_known_figures()
 * @param int   $step    the smallest unit of the money, in hundredths
 * @return array the figures
 */
function pg_subscription_whole_unit_figures(array $figures, $step)
{
    $step = max(1, (int) $step);

    if (($step === 1) || ($figures['total'] % $step !== 0) || ($figures['price'] % $step === 0)) {
        return $figures;
    }

    $most = intdiv($figures['total'], $figures['quantity']);
    $price = min((int) pg_round_to_step($figures['price'], $step), $most - $most % $step);

    return array_merge($figures, array(
        'price'    => $price,
        'subtotal' => $price * $figures['quantity'],
        'tax'      => $figures['total'] - $price * $figures['quantity'],
    ));
}
