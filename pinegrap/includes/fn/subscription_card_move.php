<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card page of a running subscription ("Update card" in My Account and
 * the link of a failed payment's mail, subscription_card.php), and the
 * subscription that changes its payment service with it.
 *
 * A store that takes its cards with another service now keeps the running
 * subscriptions at the old one. A customer who enters a new card enters it at
 * the service of now, when that one keeps a card without a payment, and the
 * subscription is charged there from its next date:
 *
 *   opening   the new service's page is asked for (the driver's new_card()).
 *             A card_move_opened event keeps the driver and the page's name,
 *             sealed; the subscription itself stays as it is
 *   settling  the new service is asked what became of the page
 *             (new_card_result()): when the customer comes back, when the
 *             service sends a message, and before the daily renewals. Only
 *             its own "saved" moves the row; the visitor's return proves
 *             nothing
 *   the move  driver and card change in one UPDATE, inside the renewal's row
 *             lock and only while no charge is open at the old service. Price,
 *             currency, dates and tries stay, so a date is charged once, by
 *             one service. A card_moved event names both services
 *   after it  the old service forgets the old card, unless another running
 *             subscription is charged to it
 *
 * The same steps take a new card at the service the subscription stays with,
 * when that one does not have the customer of the saved card any more
 * (includes/fn/subscription_card_account.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * The service a subscription moves to when its customer enters a new card:
 * the one of the chosen Payment Gateway, when it is another one and can take
 * the subscription over.
 *
 * @param array  $row     the subscriptions row (driver, currency)
 * @param string $chosen  the chosen gateway's driver, '' for none
 * @param array  $service what that driver can do: recurring (its recurring
 *                        mode), new_card (bool), keys_missing (bool),
 *                        takes_currency (bool)
 * @return string driver key; '' when the card stays with the old service
 */
function pg_subscription_card_move_decide($row, $chosen, $service)
{
    return (((string) $chosen !== '')
        && ((string) $chosen !== (string) ($row['driver'] ?? ''))
        && (($service['recurring'] ?? '') === 'store')
        && !empty($service['new_card'])
        && empty($service['keys_missing'])
        && !empty($service['takes_currency'])) ? (string) $chosen : '';
}

/**
 * Whether a renewal of the row was sent to its payment service and the
 * outcome is not known: a held row, or a due one whose run was cut short
 * after the charge may have gone out.
 *
 * @param array      $row  the subscriptions row
 * @param array|null $note the row's open renewal_sent event
 * @return bool
 */
function pg_subscription_card_charge_open($row, $note)
{
    return ((int) ($row['next_charge_at'] ?? 0) === 0) || pg_subscription_renewal_note_is_current($note, $row);
}

/**
 * The attempts to move a subscription that are not settled yet.
 *
 * @param array $events the row's card_move_opened, card_moved and
 *                      card_move_dropped events, newest first
 * @param int   $since  older ones are over: no service keeps a page that long
 * @return array the opened events, newest first
 */
function pg_subscription_card_move_unsettled($events, $since)
{
    $opened = array();

    foreach ((array) $events as $event) {
        if ((string) $event['kind'] !== 'card_move_opened') {
            break;
        }

        if ((int) $event['created_at'] >= (int) $since) {
            $opened[] = $event;
        }
    }

    return $opened;
}

/**
 * The services a card_moved event names.
 *
 * @param string $detail subscription_events.detail: "<driver> > <driver>"
 * @return array|null array(from, to)
 */
function pg_subscription_card_move_parts($detail)
{
    $parts = explode(' > ', (string) $detail);

    return ((count($parts) === 2) && pg_payment_key_valid($parts[0]) && pg_payment_key_valid($parts[1])) ? $parts : null;
}

/**
 * What the history shows beside the events of a move. The stored detail of
 * card_move_opened is sealed and is never shown.
 *
 * @param string $kind
 * @param string $detail
 * @return string|null null for an event of another kind
 */
function pg_subscription_card_move_detail($kind, $detail)
{
    switch ((string) $kind) {
        case 'card_move_opened':
            return lang('Customer');

        case 'card_moved':
            $parts = pg_subscription_card_move_parts($detail);

            if (($parts !== null) && ($parts[0] === $parts[1])) {
                return lang(array('string' => 'Saved again at {var:1}', 'vars' => array(pg_subscription_driver_name($parts[1]))));
            }

            return ($parts === null) ? '' : lang(array('string' => 'Before: {var:1}, now: {var:2}', 'vars' => array(pg_subscription_driver_name($parts[0]), pg_subscription_driver_name($parts[1]))));

        case 'card_move_dropped':
            $reasons = array(
                'busy'    => lang('A payment was still being settled at the old payment service.'),
                'service' => lang('The store changed its payment service meanwhile.'),
                'closed'  => lang('The subscription no longer ran.'),
            );

            return $reasons[(string) $detail] ?? '';
    }

    return null;
}

/**
 * Which service a subscription came from, and when, from its history.
 *
 * @param array $row    the subscriptions row
 * @param array $events its events, newest first (kind, detail, created_at)
 * @return array|null from (driver key), at; null for one that never moved
 */
function pg_subscription_card_moved_from($row, $events)
{
    foreach ((array) $events as $event) {
        $parts = ((string) $event['kind'] === 'card_moved') ? pg_subscription_card_move_parts($event['detail']) : null;

        // A card saved again at the same service is no move.
        if (($parts !== null) && ($parts[0] !== $parts[1])) {
            return ($parts[1] === (string) ($row['driver'] ?? '')) ? array('from' => $parts[0], 'at' => (int) $event['created_at']) : null;
        }
    }

    return null;
}

/**
 * The words for a card that cannot be changed while a renewal is open.
 *
 * @return string
 */
function pg_subscription_card_busy_text()
{
    return lang('A payment of this subscription is still being settled, so its card cannot be changed now. Please try again once it is settled.');
}

/* ---------------------------------------------------------------------------
   The database and the payment services
   --------------------------------------------------------------------------- */

/**
 * The part of pg_subscription_customer_io() this file adds.
 *
 * @return array
 */
function pg_subscription_card_move_io()
{
    return array(
        'move_to' => 'pg_subscription_card_move_target',
        'sent_open' => pg_subscription_renewal_ask_io()['sent_open'],
        'seal' => 'pg_subscription_card_ref_seal',
        'open' => 'pg_subscription_card_ref_open',
        'elsewhere' => function ($row) {
            return array_column(pg_subscription_cards_elsewhere($row), 'card_ref');
        },
        'return_to' => function ($id) {
            $url = pg_subscription_card_url((int) $id, time());

            return ($url === '') ? '' : pg_tr_script_url($url . '&r=1');
        },
        'moves' => function ($id) {
            return (array) db_items("SELECT id, kind, detail, created_at FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND kind IN ('card_move_opened', 'card_moved', 'card_move_dropped')
                ORDER BY id DESC LIMIT 10");
        },
        'card_result' => function ($driver, $driver_row, $page) {
            return pg_payment_call((string) $driver, 'new_card_result', array($driver_row, $page));
        },
        'move' => function ($row, $driver, $card_ref, $card_last4) {
            $result = db_q("UPDATE subscriptions SET driver = ?, card_ref = ?, card_last4 = ?, updated_at = ?
                WHERE (id = ?) AND (driver = ?) AND (status = ?) AND (next_charge_at = ?) AND (card_ref = ?)",
                array($driver, $card_ref, $card_last4, time(), (int) $row['id'], (string) $row['driver'], (string) $row['status'], (int) $row['next_charge_at'], (string) $row['card_ref']));

            return $result && (mysqli_affected_rows(db::$con) === 1);
        },
    );
}

/**
 * pg_subscription_card_move_decide() for the store as it is set now.
 *
 * @param array $row
 * @return string driver key, '' for none
 */
function pg_subscription_card_move_target($row)
{
    $chosen = (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD && defined('ECOMMERCE_PAYMENT_GATEWAY'))
        ? (string) pg_payment_driver_for_gateway(ECOMMERCE_PAYMENT_GATEWAY)
        : '';

    if (($chosen === '') || ($chosen === (string) ($row['driver'] ?? ''))) {
        return '';
    }

    return pg_subscription_card_move_decide($row, $chosen, array(
        'recurring'      => pg_payment_recurring_mode($chosen),
        'new_card'       => pg_payment_can($chosen, 'new_card') && pg_payment_can($chosen, 'new_card_result') && pg_payment_can($chosen, 'charge_renewal'),
        'keys_missing'   => pg_subscription_renewal_keys_missing($chosen),
        'takes_currency' => pg_subscription_card_service_takes($chosen, (string) ($row['currency'] ?? '')),
    ));
}

/**
 * Whether a driver charges renewals in a currency. iyzico charges the base
 * currency in the protected one when the store has it.
 *
 * @param string $driver
 * @param string $currency
 * @return bool
 */
function pg_subscription_card_service_takes($driver, $currency)
{
    $currency = strtoupper(trim((string) $currency));
    $listed = pg_payment_driver_currencies($driver);

    if ((string) $driver === 'iyzico') {
        require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
        $money = pg_payment_iyzico_renewal_money(100, $currency, pg_payment_iyzico_settings(true));
        $currency = ($money === null) ? '' : $money[1];
    }

    return ($currency !== '') && (($listed === null) || in_array($currency, $listed, true));
}

/* ---------------------------------------------------------------------------
   The card page
   --------------------------------------------------------------------------- */

/**
 * Opens the page where the customer enters a new card: at the service the
 * subscription moves to, else at the one it is charged through. When that one
 * does not have the customer of the saved card, the card is taken there as a
 * new customer's.
 *
 * @param array  $row        the subscriptions row
 * @param string $return_url where the page of its own service sends the
 *                           customer back; '' for the site's home
 * @param array  $io         pg_subscription_customer_io()
 * @return array result: redirect (url), busy (a payment is still open at the
 *               old service), shop (no service can be asked until the shop
 *               puts its keys right) or failed
 */
function pg_subscription_card_open($row, $return_url, array $io)
{
    $id = (int) $row['id'];
    $driver_row = pg_subscription_driver_row($row);
    // iyzico's card page names the buyer by the first order's e-mail.
    $first = isset($io['first_order']) ? call_user_func($io['first_order'], $row) : null;

    if (is_array($first) && isset($first['order'])) {
        $driver_row['order'] = $first['order'];
    }

    $to = isset($io['move_to']) ? (string) call_user_func($io['move_to'], $row) : '';

    if ($to !== '') {
        $opened = pg_subscription_card_open_new($row, $driver_row, $to, $io);

        // Keys the new service does not take are as good as none: the card
        // is changed at the old one.
        if ($opened['result'] !== 'shop') {
            return $opened;
        }
    }

    if (pg_subscription_renewal_wait_reason($row, $io) !== '') {
        return array('result' => 'shop', 'url' => '');
    }

    $driver_row['return_url'] = (string) $return_url;
    $answer = call_user_func($io['call'], (string) $row['driver'], 'update_card', $driver_row);
    $url = pg_subscription_card_page_url($answer);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

    if (($url === '') && pg_subscription_card_other_account($answer) && isset($io['return_to'])
        && pg_payment_can((string) $row['driver'], 'new_card')) {
        return pg_subscription_card_open_new($row, $driver_row, (string) $row['driver'], $io);
    }

    if ($url === '') {
        return array('result' => (pg_subscription_renewal_keys_refused($answer) !== '') ? 'shop' : 'failed', 'url' => '');
    }

    // The next renewal looks for the new card.
    call_user_func($io['event'], $id, 'card_update_opened', 'customer');

    return array('result' => 'redirect', 'url' => $url);
}

/**
 * Opens a service's page where the customer's card is kept as a new one, and
 * notes the page, so that the card entered there can be taken over.
 *
 * @param array  $row        the subscriptions row
 * @param array  $driver_row pg_subscription_driver_row(), with its first order
 * @param string $driver     the service
 * @param array  $io         pg_subscription_customer_io()
 * @return array result: redirect (url), busy, shop (the service does not take
 *               the site's keys) or failed
 */
function pg_subscription_card_open_new($row, $driver_row, $driver, array $io)
{
    $id = (int) $row['id'];

    if (pg_subscription_card_charge_open($row, call_user_func($io['sent_open'], $id))) {
        return array('result' => 'busy', 'url' => '');
    }

    $back = (string) call_user_func($io['return_to'], $id);

    if ($back === '') {
        return array('result' => 'failed', 'url' => '');
    }

    $answer = call_user_func($io['call'], $driver, 'new_card', array('card_ref' => '', 'return_url' => $back) + $driver_row);
    $url = pg_subscription_card_page_url($answer);

    if ($url === '') {
        return array('result' => (pg_subscription_renewal_keys_refused($answer) !== '') ? 'shop' : 'failed', 'url' => '');
    }

    $kept = (string) call_user_func($io['seal'], $driver . '|' . (string) ($answer['state']['page'] ?? ''));

    // Without the note nobody could tell what the customer enters there.
    return (($kept !== '') && (call_user_func($io['event'], $id, 'card_move_opened', $kept) > 0))
        ? array('result' => 'redirect', 'url' => $url)
        : array('result' => 'failed', 'url' => '');
}

/**
 * The https page a driver's answer sends the customer to.
 *
 * @param mixed $answer
 * @return string '' for none
 */
function pg_subscription_card_page_url($answer)
{
    $url = is_array($answer) ? (string) ($answer['redirect_url'] ?? '') : '';

    return (!empty($answer['success']) && (preg_match('~^https://~i', $url) === 1)) ? $url : '';
}

/**
 * Whether no service can be asked for a card page, so that the button is not
 * shown at all.
 *
 * @param array $row
 * @param array $io
 * @return bool
 */
function pg_subscription_card_page_closed($row, array $io)
{
    return (call_user_func($io['move_to'], $row) === '') && (pg_subscription_renewal_wait_reason($row, $io) !== '');
}

/* ---------------------------------------------------------------------------
   The move
   --------------------------------------------------------------------------- */

/**
 * Asks the new service what became of the card pages a subscription's
 * customer was sent to, and moves the subscription when a card was saved.
 * Asked again it changes nothing and answers the same.
 *
 * @param int        $id
 * @param array|null $io stand-ins for tests; null for the database
 * @return string moved, none (no card was saved: nothing changed), waiting
 *                (the service did not say, or a renewal runs: ask again), or
 *                why a saved card was not taken over: busy (a payment is open
 *                at the old service), service (the store takes its cards with
 *                another one by now), closed (the subscription no longer runs)
 */
function pg_subscription_card_move_settle($id, $io = null)
{
    $id = (int) $id;

    if ($io === null) {
        if (!pg_subscriptions_ready()) {
            return 'none';
        }

        $io = pg_subscription_customer_io();
    }

    $events = call_user_func($io['moves'], $id);
    $since = time() - 7 * 86400;
    $opened = pg_subscription_card_move_unsettled($events, $since);
    $row = $opened ? call_user_func($io['read'], $id) : null;

    if (!is_array($row)) {
        $last = $events ? $events[0] : array('kind' => '', 'detail' => '');

        return ($last['kind'] === 'card_moved') ? 'moved'
            : ((($last['kind'] === 'card_move_dropped') && in_array($last['detail'], array('busy', 'service', 'closed'), true)) ? $last['detail'] : 'none');
    }

    $result = 'none';

    foreach ($opened as $event) {
        $kept = explode('|', (string) call_user_func($io['open'], $event['detail']), 2);

        if ((count($kept) !== 2) || !pg_payment_key_valid($kept[0])) {
            continue;
        }

        list($driver, $page) = $kept;
        $asked = array('driver' => $driver, 'card_ref' => '') + $row;
        $asked['cards_elsewhere'] = call_user_func($io['elsewhere'], $asked);
        $answer = call_user_func($io['card_result'], $driver, $asked, $page);

        if (empty($answer['success'])) {
            $result = 'waiting';
        } elseif (($answer['status'] ?? '') === 'saved') {
            return pg_subscription_card_move_take($id, (int) $event['id'], $driver, $answer, $since, $io);
        }
    }

    return $result;
}

/**
 * Moves a subscription to the service that says it saved the card, inside the
 * renewal's row lock: a charge that runs keeps the old service and finishes
 * first, and the next one reads the new.
 *
 * @param int    $id
 * @param int    $event_id the card_move_opened event the card belongs to
 * @param string $driver   the new service
 * @param array  $answer   its new_card_result(): card_ref, card_last4
 * @param int    $since
 * @param array  $io
 * @return string as pg_subscription_card_move_settle()
 */
function pg_subscription_card_move_take($id, $event_id, $driver, $answer, $since, array $io)
{
    if (!call_user_func($io['lock'], $id, 10)) {
        return 'waiting';
    }

    try {
        // The return and the service's message can come together: the second
        // one finds the attempt settled.
        $events = call_user_func($io['moves'], $id);

        if (!in_array($event_id, array_map('intval', array_column(pg_subscription_card_move_unsettled($events, $since), 'id')), true)) {
            return ($events && ($events[0]['kind'] === 'card_moved')) ? 'moved' : 'none';
        }

        $row = call_user_func($io['read'], $id);
        $dropped = '';

        if (!is_array($row) || !in_array((string) $row['status'], array('active', 'past_due', 'paused'), true)) {
            $dropped = 'closed';
        } elseif (((string) $row['driver'] !== $driver) && (call_user_func($io['move_to'], $row) !== $driver)) {
            $dropped = 'service';
        } elseif (pg_subscription_card_charge_open($row, call_user_func($io['sent_open'], $id))) {
            $dropped = 'busy';
        }

        if ($dropped !== '') {
            call_user_func($io['event'], $id, 'card_move_dropped', $dropped);
            // The card nothing is charged to is not kept at the new service.
            pg_subscription_card_forget($id, $driver, array('driver' => $driver, 'card_ref' => (string) $answer['card_ref']) + (array) $row, $io);

            return $dropped;
        }

        $sealed = (string) call_user_func($io['seal'], (string) $answer['card_ref']);

        if (($sealed === '') || !call_user_func($io['move'], $row, $driver, $sealed, (string) ($answer['card_last4'] ?? ''))) {
            return 'waiting';
        }

        call_user_func($io['event'], $id, 'card_moved', $row['driver'] . ' > ' . $driver);

        // The service that keeps the new card does not have the old one.
        if (((string) $row['driver'] !== $driver) && !call_user_func($io['card_shared'], $row)) {
            pg_subscription_card_forget($id, (string) $row['driver'], pg_subscription_driver_row($row), $io);
        }

        return 'moved';
    } finally {
        call_user_func($io['unlock'], $id);
    }
}

/**
 * Has a service forget a card the subscription is not charged to any more. A
 * failure is logged and changes nothing.
 *
 * @param int    $id
 * @param string $driver
 * @param array  $driver_row card_ref opened
 * @param array  $io
 */
function pg_subscription_card_forget($id, $driver, $driver_row, array $io)
{
    $answer = call_user_func($io['call'], $driver, 'subscription_cancel', $driver_row);

    if (empty($answer['success'])) {
        call_user_func($io['log'], pg_log_lang(array(
            'string' => '{var:1} did not forget the card subscription {var:2} is not charged to any more.',
            'vars'   => array((pg_payment_log_name($driver) !== '') ? pg_payment_log_name($driver) : $driver, (int) $id),
        )));
    }
}

/**
 * Settles the moves whose customer never came back from the card page, before
 * the day's renewals are charged.
 *
 * @param int $now
 */
function pg_subscription_card_moves_run($now)
{
    $result = db_q("SELECT DISTINCT e.subscription_id AS id FROM subscription_events AS e
        INNER JOIN subscriptions AS s ON s.id = e.subscription_id
        WHERE (e.kind = 'card_move_opened') AND (e.created_at >= ?) AND s.status IN ('active', 'past_due', 'paused')
        ORDER BY e.subscription_id ASC
        LIMIT 200", array((int) $now - 2 * 86400));

    while ($result && ($found = mysqli_fetch_assoc($result))) {
        pg_subscription_card_move_settle((int) $found['id']);
    }
}
