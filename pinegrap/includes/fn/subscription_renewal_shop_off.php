<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The daily renewal run while the shop is switched off (Site Settings ›
 * Ecommerce): no renewal is charged. A subscription whose date comes moves to
 * the next date of its own series, so that on the first run after the shop is
 * on again nothing missed is due. Its history says so; the customer is not
 * written to.
 *
 * A charge that was sent before the shop was switched off is money that may
 * have been taken: the payment service is asked about it first, and a paid
 * one is booked as on any other day.
 *
 * Loaded by pg_subscription_renewals_run() only while the shop is off.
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
 * What a date that comes while the shop is off writes: the next date of the
 * subscription's series after today. The retries of a refused payment are not
 * made up for either, and the ladder starts over with the next date; the
 * status stays. Pure.
 *
 * @param array $row  the subscriptions row as read inside the lock
 * @param array $item the first order's line (recurring_start_date), empty
 *                    when it is gone
 * @param int   $now
 * @return array as pg_subscription_renewal_plan()
 */
function pg_subscription_renewal_shop_off_plan($row, $item, $now)
{
    $created_at = (int) ($row['created_at'] ?? 0);
    $first_at = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', $created_at);

    return array(
        'fields' => array(
            'updated_at'     => (int) $now,
            'next_charge_at' => pg_subscription_renewal_next_at(($first_at > 0) ? $first_at : $created_at, (string) ($row['period'] ?? ''), pg_subscription_renewal_day_end($now)),
            'retry_count'    => 0,
        ),
        'status' => '',
        'event'  => 'renewal_shop_off',
        'detail' => '',
    );
}

/**
 * Whether a charge of the attempt a due row stands at was sent and its
 * outcome is not known.
 *
 * @param array|null $row
 * @param array      $io sent_open
 * @return bool
 */
function pg_subscription_renewal_shop_off_sent($row, array $io)
{
    return is_array($row) && isset($io['sent_open'])
        && pg_subscription_renewal_note_is_current(call_user_func($io['sent_open'], (int) $row['id']), $row);
}

/**
 * One due row while the shop is off, under the renewal lock.
 *
 * @param int   $id
 * @param int   $now
 * @param array $io pg_subscription_renewal_io()
 * @return string moved; an outcome of pg_subscription_renewal_run_row() when
 *                a charge sent earlier was settled; asked (nobody could say
 *                what became of that charge: the row stays as it is);
 *                skipped (another run holds it, or it is no longer due); on
 *                (the shop was switched on meanwhile)
 */
function pg_subscription_renewal_shop_off_row($id, $now, array $io)
{
    $id = (int) $id;

    if (pg_subscription_renewal_shop_off_sent(call_user_func($io['read'], $id), $io)) {
        // The run's own question about that charge, with nothing to charge:
        // the service has no such charge, and none is sent.
        $ask = $io;
        $ask['charge'] = function () {
            return pg_payment_renewal_unsent('');
        };
        unset($ask['shop_on'], $ask['unsent_since'], $ask['card_unknown_noted'], $ask['waited']);
        $outcome = pg_subscription_renewal_run_row($id, $now, $ask);

        if ($outcome !== 'waiting') {
            return $outcome;
        }
    }

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    $row = call_user_func($io['read'], $id);
    $result = 'moved';

    if (!pg_subscription_renewal_is_due($row, $now)) {
        $result = 'skipped';
    } elseif (pg_subscription_renewal_shop_off_sent($row, $io)) {
        // Moved, the row would no longer be the one the charge belongs to.
        $result = 'asked';
    } elseif (call_user_func($io['shop_on'])) {
        $result = 'on';
    }

    if ($result === 'moved') {
        $first = call_user_func($io['first_order'], $row);
        $plan = pg_subscription_renewal_shop_off_plan($row, $first['item'] ?? array(), $now);

        if (call_user_func($io['save'], $row, $plan)) {
            call_user_func($io['event'], $id, $plan['event'], 0, 0, $plan['detail']);
        } else {
            $result = 'skipped';
        }
    }

    call_user_func($io['unlock'], $id);

    return $result;
}

/**
 * Walks every due row once. Nothing is charged, so no limit holds a run back.
 *
 * @param int   $now
 * @param array $io pg_subscription_renewal_io()
 * @return array outcome of pg_subscription_renewal_shop_off_row() => count
 */
function pg_subscription_renewals_shop_off_walk($now, array $io)
{
    $counts = array('moved' => 0, 'paid' => 0, 'ended' => 0);
    $after_at = 0;
    $after_id = 0;

    while ($rows = call_user_func($io['due'], $now, $after_at, $after_id, 25)) {
        foreach ($rows as $found) {
            $after_at = (int) $found['next_charge_at'];
            $after_id = (int) $found['id'];
            $outcome = pg_subscription_renewal_shop_off_row($after_id, $now, $io);

            if ($outcome === 'on') {
                break 2;
            }

            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
        }
    }

    return $counts;
}

/**
 * The daily run while the shop is off. What was asked for before is settled
 * as on any other day: the held charges are asked about, and one without an
 * outcome for 7 days ends its row. No VAT id is checked and no price change is
 * told, as they are about charges that are not made.
 *
 * @param int   $now
 * @param array $io    pg_subscription_renewal_io()
 * @param int   $limit
 * @return array pg_subscription_renewals_shop_off_walk()
 */
function pg_subscription_renewals_shop_off_run($now, array $io, $limit = 200)
{
    // A card the customer has just saved at another service is theirs to keep.
    pg_subscription_card_moves_run($now);

    if (isset($io['held'])) {
        pg_subscription_renewals_unanswered_alert(pg_subscription_renewals_ask_held($now, $io));
    }

    $counts = pg_subscription_renewals_shop_off_walk($now, $io);
    $counts['ended'] += pg_subscription_renewal_holds_run($now, $io, $limit);

    if ($counts['moved'] > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Commerce is switched off: {var:1} subscription renewals were not charged. They go on from their next date.',
            'vars'   => array($counts['moved']),
        )), 'UNKNOWN');
    }

    return $counts;
}
