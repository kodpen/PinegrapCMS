<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A subscription whose saved card belongs to another account of its payment
 * service: the shop put the keys of another Stripe or iyzico account in its
 * settings, or the customer was deleted at the service. The service then does
 * not have the customer the card is kept for (raw.account, the contract in
 * includes/payments/driver.php), so the card can neither be charged nor
 * changed there:
 *
 *   the renewal   waits as it is: no charge is sent, and status, tries and
 *                 date stay. A card_unknown event is written once for a date,
 *                 and its mail tells the customer to save a card again
 *   the new card  is entered as for a subscription that moves to another
 *                 service (includes/fn/subscription_card_move.php), only at
 *                 the same one
 *   afterwards    the next run charges one period to the new card, or to the
 *                 old one when the earlier account's keys are back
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
 * Whether a failed answer says that the site's account at the service does
 * not have the customer the card is kept for. Only a certain answer counts;
 * an unclear one never does. Pure.
 *
 * @param mixed $answer a driver's answer
 * @return bool
 */
function pg_subscription_card_other_account($answer)
{
    return is_array($answer) && empty($answer['success']) && empty($answer['unclear']) && (($answer['raw']['account'] ?? '') === 'other');
}

/**
 * Notes that a due renewal waits for a new card, once for its date and once
 * more after a card was saved that the service does not have either. Called
 * inside the row's lock; the mail is the caller's, after it.
 *
 * @param array  $row
 * @param string $detail the service's words
 * @param array  $io     card_unknown_noted, event, waited
 * @return int the event's id, 0 when it was noted before
 */
function pg_subscription_card_unknown_wait($row, $detail, array $io)
{
    $event_id = 0;

    if (isset($io['card_unknown_noted']) && !call_user_func($io['card_unknown_noted'], (int) $row['id'], (int) $row['next_charge_at'])) {
        $event_id = (int) call_user_func($io['event'], (int) $row['id'], 'card_unknown', 0, 0, (string) $detail);
    }

    if (isset($io['waited'])) {
        call_user_func($io['waited'], 'account', true);
    }

    return $event_id;
}

/**
 * Whether the wait for a new card is noted for a date already.
 *
 * @param int $id
 * @param int $charge_at the row's next_charge_at
 * @return bool
 */
function pg_subscription_card_unknown_noted($id, $charge_at)
{
    $day = (int) mktime(0, 0, 0, (int) date('n', (int) $charge_at), (int) date('j', (int) $charge_at), (int) date('Y', (int) $charge_at));

    $last = db_item("SELECT kind, created_at FROM subscription_events
        WHERE (subscription_id = '" . e((int) $id) . "') AND kind IN ('card_unknown', 'card_moved')
        ORDER BY id DESC LIMIT 1");

    return $last && ($last['kind'] === 'card_unknown') && ((int) $last['created_at'] >= $day);
}

/**
 * The subscriptions of a list that wait for a new card: nothing was charged
 * and no other card was saved since the service said that it does not have
 * the customer.
 *
 * @param array $ids
 * @return array id => when it was noted
 */
function pg_subscriptions_card_unknown(array $ids)
{
    $waiting = array();

    foreach (pg_subscription_last_events($ids, "kind IN ('card_unknown', 'card_moved', 'renewed', 'renewal_failed', 'renewal_pending', 'renewal_unclear', 'confirm_needed', 'status_ended')") as $id => $event) {
        if ($event['kind'] === 'card_unknown') {
            $waiting[(int) $id] = (int) $event['created_at'];
        }
    }

    return $waiting;
}

/**
 * What the customer is told: in the mail, in My Account and on the card page.
 *
 * @return string
 */
function pg_subscription_card_unknown_text()
{
    return lang('The payment service does not have the saved card of this subscription any more, so nothing was charged. Your card was not refused. Please save your card again and your subscription goes on.');
}

/**
 * What the staff reads on the subscription's page.
 *
 * @param string $driver
 * @return string
 */
function pg_subscription_card_unknown_note($driver)
{
    return lang(array(
        'string' => 'The {var:1} account of this site does not have the saved card of this subscription: the card was saved with another account, or the customer was deleted there. Nothing was charged. The subscription goes on once the customer saves a card again with "Update card" in My Account, or once the keys of the earlier account are back.',
        'vars'   => array(pg_subscription_driver_name($driver)),
    ));
}
