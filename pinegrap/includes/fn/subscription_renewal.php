<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Renewals of store-run subscriptions (includes/fn/subscriptions.php), run
 * by recurring_payment_job.php. A row that is active or past_due and whose
 * next_charge_at has come is charged through its driver's charge_renewal().
 *
 *   paid      a normal online order is written for the stored line and
 *             completed through pg_order_complete(), so stock, memberships,
 *             private folder access, the receipt, the campaigns and the ERP
 *             invoice behave as for any order; the order is tied to the
 *             subscription only through subscription_events.order_id. The
 *             next charge is one period on.
 *   failed    retry_count goes up and the row is past_due, tried again 1, 3
 *             and 7 days later; after the last step it is ended.
 *   redirect  the customer must confirm the charge (Stripe's
 *             authentication_required): past_due, the link kept on the event,
 *             no charge until the customer has confirmed it.
 *   pending   the service decides later; unclear: nobody knows whether the
 *             money was taken. Either way no further charge: next_charge_at
 *             is set to 0 until the outcome is settled.
 *   waiting   the store cannot ask for the payment: the stored card is
 *             sealed with another encryption key (a backup restored on
 *             another installation), its payment service has no keys here,
 *             refuses them or was not reached, or the store could not make
 *             the charge. Not the customer's failure, so the row stays
 *             as it is, nobody but the staff is told, and it is charged once
 *             it can be asked for.
 *
 * Each row is charged under a named database lock and read again inside it,
 * and its update is conditional on the values read, so two runs at once
 * never charge one renewal twice. A charge is written down before it is sent
 * (includes/fn/subscription_renewal_ask.php): a run cut short before the
 * update, and a row held without an answer, ask the service about that charge
 * before anything else.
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
 * The query of the subscriptions due for a charge, oldest due first, after
 * the last row read. Placeholders: the end of today
 * (pg_subscription_renewal_day_end()), the last row's next_charge_at twice
 * and its id (0 for the first batch), and how many rows. next_charge_at 0 is
 * a row held until an outcome is settled, never due.
 *
 * @return string
 */
function pg_subscription_renewal_due_sql()
{
    return "SELECT id, next_charge_at, card_ref, driver FROM subscriptions
        WHERE status IN ('active', 'past_due') AND next_charge_at > 0 AND next_charge_at <= ?
            AND ((next_charge_at > ?) OR ((next_charge_at = ?) AND (id > ?)))
        ORDER BY next_charge_at ASC, id ASC
        LIMIT ?";
}

/**
 * The last second of a day. A subscription is charged on the day its screens
 * and mails name, whatever hour the daily job runs at: compared by the hour,
 * a charge due in the afternoon waited for the next day's run, and a
 * membership it renews had ended the midnight before.
 *
 * @param int $now
 * @return int unix time, in the site's time zone
 */
function pg_subscription_renewal_day_end($now)
{
    $now = (int) $now;

    return (int) mktime(23, 59, 59, (int) date('n', $now), (int) date('j', $now), (int) date('Y', $now));
}

/**
 * Whether a row read inside the lock is still due: its day has come.
 *
 * @param array|null $row
 * @param int        $now
 * @return bool
 */
function pg_subscription_renewal_is_due($row, $now)
{
    return is_array($row)
        && in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true)
        && ((int) ($row['next_charge_at'] ?? 0) > 0)
        && ((int) $row['next_charge_at'] <= pg_subscription_renewal_day_end($now));
}

/**
 * The statuses a subscription can still charge its customer in: those the
 * renewal charges, and those that may go back to one (a paused row). Asked of
 * the rules themselves, status by status. Pure.
 *
 * @return string[]
 */
function pg_subscription_renewal_charging_statuses()
{
    $now = time();
    $charged = array_filter(pg_subscription_statuses(), function ($status) use ($now) {
        return pg_subscription_renewal_is_due(array('status' => $status, 'next_charge_at' => $now), $now);
    });

    return array_values(array_filter(pg_subscription_statuses(), function ($status) use ($charged) {
        foreach ($charged as $to) {
            if (($status === $to) || pg_subscription_transition_allowed($status, $to)) {
                return true;
            }
        }

        return false;
    }));
}

/**
 * Whether a stored card_ref is sealed and the site's key does not open it:
 * the backup was restored on an installation with another encryption key. An
 * empty or a plain card_ref is not sealed, so it is not this. An older value
 * (AES-256-CBC) has no tag: one that opens to other bytes under a wrong key
 * is not told from a card.
 *
 * @param mixed       $stored subscriptions.card_ref
 * @param string|null $key    null is ENCRYPTION_KEY
 * @return bool
 */
function pg_subscription_renewal_card_unreadable($stored, $key = null)
{
    if (!pg_subscription_card_ref_is_sealed($stored)) {
        return false;
    }

    $parts = explode(':', $stored, 2);

    return pg_ssl_keys_open($parts[0], $parts[1], $key) === null;
}

/**
 * Whether this site lacks a key a renewal of a payment service needs: never
 * entered, removed (Disconnect), or stored but not opened by the site's
 * encryption key. Asked before the service is, for every driver:
 *
 *   iyzico        signs each request with both keys, so either missing is it
 *   Stripe        charges with the secret key alone; the publishable key
 *                 draws the checkout's card form
 *   an add-on's   every key it requires
 *   not installed there is nothing to ask with
 *
 * Whether the driver takes the store's new payments does not matter: a
 * running subscription stays with the service that keeps its card.
 *
 * @param string $driver driver key
 * @return bool
 */
function pg_subscription_renewal_keys_missing($driver)
{
    $definition = pg_payment_driver((string) $driver);

    if (($definition === null) || !pg_payment_load((string) $driver)) {
        return true;
    }

    if ((string) $driver === 'iyzico') {
        require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
        $settings = pg_payment_iyzico_settings();

        return (trim($settings['api_key']) === '') || (trim($settings['secret_key']) === '');
    }

    return pg_subscription_renewal_fields_missing((string) $driver, pg_payment_fields((string) $driver), pg_payment_settings((string) $driver));
}

/**
 * pg_subscription_renewal_keys_missing() of a driver whose keys are its own
 * fields. Pure.
 *
 * @param string $driver
 * @param array  $fields   pg_payment_fields()
 * @param array  $settings pg_payment_settings()
 * @return bool
 */
function pg_subscription_renewal_fields_missing($driver, $fields, $settings)
{
    if ((string) $driver === 'stripe') {
        $fields = array_filter($fields, function ($field) {
            return $field['name'] === 'secret_key';
        });
    }

    return !pg_payment_driver_keys_complete($fields, $settings);
}

/**
 * Whether a payment service's answer says that it does not take the site's
 * own keys (raw.keys, pg_payment_answer()): nothing was charged, and no card
 * could have been. Only an answer that is certain counts; an unclear one
 * never does. Pure.
 *
 * @param mixed $answer a driver's answer
 * @return string '' or raw.keys: 'refused' (no request of this site is
 *                taken) or 'mode' (test keys beside this live subscription)
 */
function pg_subscription_renewal_keys_refused($answer)
{
    if (!is_array($answer) || !empty($answer['success']) || !empty($answer['unclear'])) {
        return '';
    }

    $keys = (string) ($answer['raw']['keys'] ?? '');

    return in_array($keys, array('refused', 'mode'), true) ? $keys : '';
}

/**
 * Why the store cannot ask for a row's payment, before any service is asked.
 *
 * @param array $row the subscriptions row (card_ref, driver)
 * @param array $io  unreadable, keys_missing (pg_subscription_renewal_io())
 * @return string card, missing, or '' when it can be asked
 */
function pg_subscription_renewal_wait_reason($row, array $io)
{
    if (isset($io['unreadable']) && call_user_func($io['unreadable'], $row['card_ref'] ?? '')) {
        return 'card';
    }

    if (isset($io['keys_missing']) && call_user_func($io['keys_missing'], (string) ($row['driver'] ?? ''))) {
        return 'missing';
    }

    return '';
}

/**
 * The staff alert's sentence about the renewals that wait for one reason. At
 * most 250 characters in every language, the alert's length
 * (pg_ops_alert_clean_detail()).
 *
 * @param int    $waiting
 * @param string $reason card, missing, refused, unreached, unsent (the
 *                       request for the charge was not taken), order (the
 *                       first order is gone) or account (the service's
 *                       account does not have the saved cards)
 * @param string $driver the driver whose keys they wait for
 * @return string
 */
function pg_subscription_renewals_waiting_line($waiting, $reason = 'card', $driver = '')
{
    if (($reason !== 'card') && (pg_payment_driver((string) $driver) === null)) {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. Their payment service is not on this site any more: {var:2}. Nothing was charged and no customer was told. They go on once it is installed again.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'missing') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. The keys of {var:2} are missing on this site. Nothing was charged and no customer was told. They go on once the keys are entered again.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'unreached') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. {var:2} could not be reached from this site for the second day. Nothing was charged and no customer was told. They go on once it answers.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'unsent') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. {var:2} did not take the request for the payment, so no card was asked and no customer was told. The reason is in the history of each subscription.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'account') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. The {var:2} account of this site does not have their saved cards. Nothing was charged. They go on once each customer saves a card again, or once the keys of the earlier account are back.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'order') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. Their first order or its line is not on this site any more. Nothing is sent to {var:2} and no customer is told. Cancel those that should not go on.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    if ($reason === 'refused') {
        return lang(array(
            'string' => 'Subscriptions waiting for their renewal: {var:1}. {var:2} refuses the keys stored on this site (wrong, withdrawn or of the other mode). Nothing was charged and no customer was told. They go on once the keys and the mode are right.',
            'vars'   => array((int) $waiting, pg_subscription_driver_name($driver)),
        ));
    }

    return lang(array(
        'string' => 'Subscriptions waiting for their renewal: {var:1}. This site\'s encryption key does not open their stored cards. Nothing was charged and no customer was told. They go on once config.php holds the earlier key again.',
        'vars'   => array((int) $waiting),
    ));
}

/**
 * Whether a legacy PayPal Payments Pro recurring profile has ended, read
 * from a GetRecurringPaymentsProfileDetails answer (parse_str() of the NVP
 * body). recurring_payment_job.php then turns the order line's profile off
 * and runs the product's "profile disabled" actions. An unknown profile ID
 * (error 11552) or a cancelled, suspended or expired status ends it; any
 * other error, or no answer at all, leaves it for the next run. PayPal sends
 * L_ERRORCODE0 only on a failure and STATUS only on a success, so a missing
 * key reads as empty.
 *
 * @param array|null $response
 * @return bool
 */
function pg_paypal_recurring_profile_ended($response)
{
    if (!is_array($response) || !$response) {
        return false;
    }

    if ((string) ($response['L_ERRORCODE0'] ?? '') === '11552') {
        return true;
    }

    return in_array((string) ($response['STATUS'] ?? ''), array(
        'CancelledProfile', 'Cancelled',
        'SuspendedProfile', 'Suspended',
        'ExpiredProfile', 'Expired',
    ), true);
}

/**
 * What a charge_renewal() answer (pg_payment_answer()) means for the row.
 *
 * @param array $answer
 * @return string paid | pending | confirm | unclear | failed (the service
 *                refused the card) | unsent (the card was never asked)
 */
function pg_subscription_renewal_outcome($answer)
{
    if (!is_array($answer)) {
        return 'unclear';
    }

    if (!empty($answer['success'])) {
        $status = (string) ($answer['status'] ?? '');

        if ($status === 'paid') {
            return 'paid';
        }

        if ($status === 'pending') {
            return 'pending';
        }

        if (($status === 'redirect') && ((string) ($answer['redirect_url'] ?? '') !== '')) {
            return 'confirm';
        }

        return 'unclear';
    }

    $charge = empty($answer['unclear']) ? (string) ($answer['charge'] ?? '') : '';

    // A driver that does not say what became of the charge cannot tell.
    return ($charge === 'refused') ? 'failed' : (($charge === 'unsent') ? 'unsent' : 'unclear');
}

/**
 * The next charge after a paid renewal: the first date of the subscription's
 * own series (the first charge, then one period after another) that is
 * still to come. A run a day late or a retry that paid days later does not
 * move the series; a row held for longer skips the periods it missed rather
 * than charging them. Pure.
 *
 * @param int    $created_at the first charge
 * @param string $period
 * @param int    $now
 * @return int unix time, 0 for an unknown period or no first charge
 */
function pg_subscription_renewal_next_at($created_at, $period, $now)
{
    $created_at = (int) $created_at;

    if ($created_at <= 0) {
        return pg_subscription_next_charge_at((int) $now, $period);
    }

    $anchor = (int) date('j', $created_at);
    $next = pg_subscription_next_charge_at($created_at, $period, $anchor);

    // Each date is counted from the first charge, not from the date before
    // it: a date in the hour the clocks skip falls an hour later, and taken
    // as the next start it would move every later charge by that hour.
    // Ten years of weekly charges at most; one step further than that is
    // counted from now.
    for ($step = 1; ($next > 0) && ($next <= (int) $now) && ($step <= 600); $step++) {
        $next = pg_subscription_next_charge_at($created_at, $period, $anchor, $step + 1);
    }

    return ($next > (int) $now) ? $next : pg_subscription_next_charge_at((int) $now, $period, $anchor);
}

/**
 * The renewal order's figures: the unit price and quantity of its line, and
 * the tax that makes up the subscription's amount. With $item['today'] an
 * amount the store charges today is split at the product's price and today's
 * tax rate, and one of before a change as the line it was charged with
 * (pg_subscription_renewal_known_figures()). Without it (the product or the
 * first recipient is gone) the first order's line is scaled to the amount.
 * Pure.
 *
 * @param array $subscription the subscriptions row (amount, currency)
 * @param array $item         the first order's line (price, quantity,
 *                            tax_total, tax_rate; today:
 *                            pg_subscription_price_today(), with last, the
 *                            last renewal order's line)
 * @return array|null price, quantity, subtotal, tax, total, rate when the
 *                    line's tax rate is known, and discount when no unit
 *                    price of that quantity comes to the amount
 *                    (pg_subscription_figures_of_net()); null when the line
 *                    cannot carry the amount
 */
function pg_subscription_renewal_figures($subscription, $item)
{
    $amount = (int) ($subscription['amount'] ?? 0);

    if (($amount > 0) && is_array($item['today'] ?? null)) {
        $known = pg_subscription_renewal_known_figures($amount, $item);

        if ($known !== null) {
            return pg_subscription_whole_unit_figures($known, (int) ($item['today']['step'] ?? 1));
        }
    }

    $quantity = max(1, (int) ($item['quantity'] ?? 1));
    $price = (int) round((float) ($item['price'] ?? 0));

    if (!empty($item['include_tax'])) {
        // The unit price is the amount's share: the tax is inside it.
        return (($amount > 0) && ($price > 0))
            ? pg_subscription_figures_tax_inside($amount, $quantity, pg_subscription_renewal_line_rate($item,
                array('subtotal' => $price * $quantity, 'tax' => (int) round((float) ($item['tax_total'] ?? 0)))), pg_currency_minor_step((string) ($subscription['currency'] ?? '')))
            : null;
    }

    if (isset($item['tax_total']) && ($price > 0)) {
        $line_total = $price * $quantity + (int) round((float) $item['tax_total']);

        // The amount is another than the line's: the unit price moves with it
        // and the tax keeps the line's rate.
        if (($line_total > 0) && ($amount > 0) && ($amount !== $line_total)) {
            if ($quantity > 1) {
                return pg_subscription_figures_of_net($amount, $price * $quantity * $amount / $line_total, $quantity, pg_currency_minor_step((string) ($subscription['currency'] ?? '')));
            }

            $price = (int) round($price * $amount / $line_total);

            if ($price > $amount) {
                $price = $amount;
            }

            // In whole units of the money, as the amount is: half a yen
            // cannot be written. A line too cheap for that keeps its price.
            $step = pg_money_step_kept(pg_currency_minor_step((string) ($subscription['currency'] ?? '')), array($amount));
            $whole = min((int) pg_round_to_step($price, $step), $amount - $amount % $step);
            $price = ($whole > 0) ? $whole : $price;
        }
    }

    $subtotal = $price * $quantity;

    if (($amount <= 0) || ($price <= 0) || ($subtotal > $amount)) {
        return null;
    }

    return array(
        'price'    => $price,
        'quantity' => $quantity,
        'subtotal' => $subtotal,
        'tax'      => $amount - $subtotal,
        'total'    => $amount,
    );
}

/**
 * A renewal's figures of several pieces from what they come to without tax:
 * the lowest unit price that covers it, and what the pieces come to above it
 * as the order's discount. So price, discount and tax add up to the amount
 * to the last unit, and the tax never takes a rounding rest. Pure.
 *
 * @param int       $amount   minor units, what is charged
 * @param int|float $net      the amount without its tax; the amount itself
 *                            where the prices hold their tax
 * @param int       $quantity
 * @param int       $step     the smallest unit of the money, in hundredths
 * @return array pg_subscription_renewal_figures(), with discount when it is
 *               not 0
 */
function pg_subscription_figures_of_net($amount, $net, $quantity, $step)
{
    // An amount in fractions of a unit, charged before amounts were whole,
    // keeps them.
    $step = max(1, (int) pg_money_step_kept($step, array($amount)));
    $net = min((int) $amount, max($step, (int) pg_round_to_step((int) round($net), $step)));
    $price = intdiv($net + $quantity * $step - 1, $quantity * $step) * $step;
    $figures = array(
        'price'    => $price,
        'quantity' => $quantity,
        'subtotal' => $price * $quantity,
        'tax'      => $amount - $net,
        'total'    => $amount,
    );

    return ($figures['subtotal'] > $net) ? $figures + array('discount' => $figures['subtotal'] - $net) : $figures;
}

/**
 * The figures of a renewal whose first order's prices hold their tax: the
 * amount is the unit price times the quantity, less the discount of a rest
 * (pg_subscription_figures_of_net()); the tax is worked out of it and adds
 * nothing. Pure.
 *
 * @param int   $amount   minor units
 * @param int   $quantity
 * @param float $rate     percent
 * @param int   $step     the smallest unit of the money, in hundredths
 * @return array pg_subscription_renewal_figures()
 */
function pg_subscription_figures_tax_inside($amount, $quantity, $rate, $step)
{
    return array(
        'tax'  => pg_tax_inside($amount, $rate, pg_money_step_kept($step, array($amount))),
        'rate' => (float) $rate,
    ) + pg_subscription_figures_of_net($amount, $amount, $quantity, $step);
}

/**
 * pg_subscription_renewal_figures() where today's price and tax rate are
 * known. In this order: what the store charges today; the last renewal
 * order's line, then the first order's, when its total is the amount (a
 * change is told but its date has not come); else the amount split at
 * today's rate, as the tax is due on the day of the charge. An amount told
 * before the buyer's VAT id ended, or before it held again, is split at the
 * rate it was made with (charged_rate). Pure.
 *
 * @param int   $amount minor units, more than 0
 * @param array $item   the first order's line with today
 * @return array|null null when no line can be made
 */
function pg_subscription_renewal_known_figures($amount, $item)
{
    $today = $item['today'];
    $quantity = max(1, (int) ($item['quantity'] ?? 1));
    $price = (int) pg_round_to_step((int) round((float) ($today['price'] ?? 0)), (int) ($today['step'] ?? 1));
    $rate = (float) ($today['rate'] ?? 0);

    if (pg_subscription_price_amount($item, $price) !== $amount) {
        $price = 0;

        foreach (array($today['last'] ?? null, $item) as $line) {
            if (!is_array($line) || !isset($line['tax_total']) || pg_subscription_address_line_elsewhere($line, $today)) {
                continue;
            }

            $line_price = (int) round((float) ($line['price'] ?? 0));
            $line_quantity = max(1, (int) ($line['quantity'] ?? 1));
            $tax = (int) round((float) $line['tax_total']);

            if (($line_price > 0) && ($line_price * $line_quantity + pg_order_tax_added($item['include_tax'] ?? 0, $tax) === $amount)) {
                $price = $line_price;
                $quantity = $line_quantity;
                $rate = pg_subscription_renewal_line_rate($line, array('subtotal' => $price * $quantity, 'tax' => $tax));
                break;
            }
        }
    }

    if ($price <= 0) {
        $rate = (float) ($today['charged_rate'] ?? $rate);
    }

    if (!empty($item['include_tax'])) {
        // Both taxed: a changed rate moved no amount and waits for no
        // notice's date, the tax inside is today's.
        $rate = (($rate > 0) && ((float) ($today['rate'] ?? 0) > 0)) ? (float) $today['rate'] : $rate;

        return pg_subscription_figures_tax_inside($amount, $quantity, $rate, (int) ($today['step'] ?? 1));
    }

    $step = max(1, (int) ($today['step'] ?? 1));

    if (($quantity > 1) && (($price <= 0) || ($price % $step !== 0))) {
        return array('rate' => $rate) + pg_subscription_figures_of_net($amount, ($price > 0) ? $price * $quantity : $amount / (1 + $rate / 100), $quantity, $step);
    }

    if ($price <= 0) {
        $price = min((int) round($amount / (1 + $rate / 100)), $amount);
    }

    if ($price <= 0) {
        return null;
    }

    // In whole units of the money: half a yen cannot be written.
    $most = intdiv($amount, $quantity);
    $price = min((int) pg_round_to_step($price, $step), $most - $most % $step);

    return array(
        'price'    => $price,
        'quantity' => $quantity,
        'subtotal' => $price * $quantity,
        'tax'      => $amount - $price * $quantity,
        'total'    => $amount,
        'rate'     => $rate,
    );
}

/**
 * What a renewal outcome writes to the row: the columns, the event and its
 * detail. Pure.
 *
 * @param array  $row     the subscriptions row as read inside the lock
 * @param string $outcome pg_subscription_renewal_outcome()
 * @param array  $answer  the driver's answer
 * @param int    $now
 * @param array  $item    the first order's line (recurring_start_date: the
 *                        series of a line that started later begins then)
 * @param bool   $last    a paid charge is the line's last payment: the row
 *                        ends instead of moving one period
 * @return array fields (column => value), status (the status after, or ''
 *               when it stays), event, detail
 */
function pg_subscription_renewal_plan($row, $outcome, $answer, $now, $item = array(), $last = false)
{
    $now = (int) $now;
    $status = (string) ($row['status'] ?? '');
    $retry_count = (int) ($row['retry_count'] ?? 0);
    $fields = array('updated_at' => $now);
    $to = '';
    $detail = '';

    switch ($outcome) {
        case 'paid':
            // The series starts with the first charge: the order's time, or
            // the start date of a line that started later.
            // Counted from the end of the day: the date paid now may be later
            // today, and would be due again at the next run.
            $first_at = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', (int) ($row['created_at'] ?? 0));
            $fields['next_charge_at'] = pg_subscription_renewal_next_at(($first_at > 0) ? $first_at : (int) ($row['created_at'] ?? 0), (string) ($row['period'] ?? ''), pg_subscription_renewal_day_end($now));
            $fields['retry_count'] = 0;
            $to = $last ? 'ended' : (($status === 'past_due') ? 'active' : '');
            $event = 'renewed';
            break;

        case 'failed':
            $retry_count = min(255, $retry_count + 1);
            $retry_at = pg_subscription_retry_at($now, $retry_count);
            $fields['retry_count'] = $retry_count;
            $fields['next_charge_at'] = $retry_at;
            $to = ($retry_at > 0) ? (($status === 'past_due') ? '' : 'past_due') : 'ended';
            $event = 'renewal_failed';
            $detail = (string) ($answer['error'] ?? '');
            break;

        case 'confirm':
            // Held until the customer confirms the charge on the service's
            // page: a charge of the ladder meanwhile could take it twice.
            $fields['next_charge_at'] = 0;
            $to = ($status === 'past_due') ? '' : 'past_due';
            $event = 'confirm_needed';
            // Whole, for the e-mail; the event keeps what its column holds.
            $detail = (string) ($answer['redirect_url'] ?? '');
            break;

        case 'pending':
            $fields['next_charge_at'] = 0;
            $event = 'renewal_pending';
            $detail = (string) ($answer['transaction_id'] ?? '');
            break;

        default:
            $fields['next_charge_at'] = 0;
            $event = 'renewal_unclear';
            $detail = (string) ($answer['error'] ?? '');
            break;
    }

    if ($to !== '') {
        $moved = pg_subscription_transition_fields($row, $to, $now);

        if ($moved === null) {
            $to = '';
        } else {
            unset($moved['status']);
            $fields = array_merge($fields, $moved);
        }
    }

    if ($to === 'ended') {
        $fields['next_charge_at'] = 0;
    }

    return array('fields' => $fields, 'status' => $to, 'event' => $event, 'detail' => $detail);
}

/**
 * How many payments a row still has to take: the line's
 * recurring_number_of_payments (the number on the receipt) less the
 * payments made. The order's own charge is the first payment of a line
 * charged in the order; a line that started later was not charged in the
 * order, so all its payments are renewals. Pure.
 *
 * @param array $row     the subscriptions row
 * @param array $item    the first order's line
 * @param int   $renewed the row's paid renewals (its 'renewed' events)
 * @return int -1 when the line runs until cancelled (0 or no number), else
 *             the payments left, never below 0
 */
function pg_subscription_renewal_payments_left($row, $item, $renewed)
{
    $payments = (int) ($item['recurring_number_of_payments'] ?? 0);

    if ($payments <= 0) {
        return -1;
    }

    $later = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', (int) ($row['created_at'] ?? 0)) > 0;
    $made = ($later ? 0 : 1) + max(0, (int) $renewed);

    return max(0, $payments - $made);
}

/**
 * The card a renewal answered, when it is another than the stored one (the
 * customer replaced the card on the service's page): sealed again for the
 * row. Pure but for the seal it is given.
 *
 * @param array    $answer   the driver's answer
 * @param string   $current  the stored card_ref, opened
 * @param callable $seal     pg_subscription_card_ref_seal()
 * @return array card_ref and card_last4 to write; empty when nothing changes
 */
function pg_subscription_renewal_card_fields($answer, $current, $seal)
{
    $card_ref = trim((string) ($answer['card_ref'] ?? ''));

    if (($card_ref === '') || ($card_ref === (string) $current)) {
        return array();
    }

    $sealed = (string) call_user_func($seal, $card_ref);

    if ($sealed === '') {
        return array();
    }

    $fields = array('card_ref' => $sealed);
    $last4 = (string) ($answer['card_last4'] ?? '');

    if (preg_match('/^[0-9]{4}$/', $last4) === 1) {
        $fields['card_last4'] = $last4;
    }

    return $fields;
}

/**
 * The other subscriptions that go to the new card with this one: those charged
 * to the same old card, when that card is gone from the service or when the
 * customer opened the card page for them too. Written at once, as at their own
 * renewal the new card is another subscription's and nothing tells it from the
 * card of a customer who removed theirs and entered none. Pure but for the
 * page's question.
 *
 * @param array    $others   pg_subscription_cards_elsewhere()
 * @param string   $card_ref the replaced card, opened
 * @param bool     $gone     the service no longer has the replaced card
 * @param callable $opened   whether the card page of a subscription was
 *                           opened since its last renewal, by its id
 * @return int[] subscription ids
 */
function pg_subscription_renewal_card_followers($others, $card_ref, $gone, $opened)
{
    $ids = array();

    foreach (((string) $card_ref !== '') ? $others : array() as $other) {
        if (((string) $other['card_ref'] === (string) $card_ref) && ($gone || call_user_func($opened, (int) $other['id']))) {
            $ids[] = (int) $other['id'];
        }
    }

    return $ids;
}

/**
 * Writes the new card to a subscription that followed another one to it, only
 * while it is still charged to the replaced card.
 *
 * @param int    $id
 * @param string $from   the replaced card_ref, opened
 * @param array  $fields pg_subscription_renewal_card_fields()
 */
function pg_subscription_renewal_card_follow($id, $from, $fields)
{
    $stored = (string) db_value("SELECT card_ref FROM subscriptions WHERE id = '" . e((int) $id) . "'");

    if (($from === '') || (pg_subscription_card_ref_open($stored) !== $from)) {
        return;
    }

    db("UPDATE subscriptions
        SET card_ref = '" . e((string) $fields['card_ref']) . "'"
            . (isset($fields['card_last4']) ? ", card_last4 = '" . e((string) $fields['card_last4']) . "'" : '') . "
        WHERE (id = '" . e((int) $id) . "') AND (card_ref = '" . e($stored) . "')");
}

/**
 * The status a row has after its plan was saved. Pure.
 *
 * @param array $row  the row as read
 * @param array $plan pg_subscription_renewal_plan()
 * @return string
 */
function pg_subscription_renewal_status_after($row, $plan)
{
    return ((string) ($plan['status'] ?? '') !== '') ? (string) $plan['status'] : (string) ($row['status'] ?? '');
}

/* ---------------------------------------------------------------------------
   One renewal
   --------------------------------------------------------------------------- */

/**
 * Charges one due subscription. Everything that touches the database or
 * the payment service goes through $io (pg_subscription_renewal_io()), so
 * the order of the steps can be tested.
 *
 * @param int   $id
 * @param int   $now
 * @param array $io lock, unlock, read, first_order, charge, seal, save,
 *                  write_order, log, event, mail, paid_count (the row's
 *                  'renewed' events); price_notice (the latest price
 *                  notice) when price changes are applied; commission (the
 *                  affiliate's commission of a written renewal order);
 *                  unreadable (whether the site's key does not open a
 *                  card_ref); keys_missing (whether the site lacks a
 *                  driver's keys); card_page_opened (whether the customer opened
 *                  the service's card page since the last renewal) and
 *                  cards_elsewhere (their other running subscriptions with
 *                  their cards, pg_subscription_cards_elsewhere()); card_follow
 *                  (writes the new card to one that followed); open (the
 *                  opposite of seal); today (the product's price and tax rate now)
 *                  for the price notices; settled (whether the affiliates'
 *                  profiles are in the shop's base currency); sent_open,
 *                  sent_write, sent_close and unsent_since
 *                  (pg_subscription_renewal_ask_io()); ask (the driver's
 *                  renewal_result()); waited (told why a row waits); shop_on
 *                  (whether the shop is on now)
 * @return string the outcome, 'skipped' when another run holds the row, it
 *                is no longer due or the profiles are not settled, 'closed'
 *                when the shop is switched off, 'waiting' when its card is sealed with
 *                another key, its service's keys are missing or refused, the
 *                service was not reached or the store could not make the charge,
 *                'ended' when the line's number of payments was reached
 */
function pg_subscription_renewal_run_row($id, $now, array $io)
{
    $id = (int) $id;

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    // Read again inside the lock: a run that finished this row meanwhile
    // has moved next_charge_at, and nothing is charged twice.
    $row = call_user_func($io['read'], $id);

    if (!pg_subscription_renewal_is_due($row, $now)) {
        call_user_func($io['unlock'], $id);

        return 'skipped';
    }

    // The shop was switched off while the run was under way: the row stays as
    // it is, for the next run.
    if (isset($io['shop_on']) && !call_user_func($io['shop_on'])) {
        call_user_func($io['unlock'], $id);

        return 'closed';
    }

    // While the shop moves to another base currency nothing is charged before
    // the affiliates' profiles are converted: the row stays due.
    if (isset($io['settled']) && !call_user_func($io['settled'])) {
        call_user_func($io['unlock'], $id);

        return 'skipped';
    }

    // The site cannot open its own stored card, or has no keys of the
    // service: the row stays due as it is.
    if (pg_subscription_renewal_wait_reason($row, $io) !== '') {
        call_user_func($io['unlock'], $id);

        return 'waiting';
    }

    // A price change noticed for a date that has come is charged from this
    // renewal on, and written to the row with the outcome.
    $new_amount = isset($io['price_notice']) ? pg_subscription_price_due($row, call_user_func($io['price_notice'], $id), $now) : 0;

    if ($new_amount > 0) {
        $row['amount'] = $new_amount;
    }

    $first = call_user_func($io['first_order'], $row);

    if (!is_array($first) || !isset($first['order'], $first['item'])
        || (pg_subscription_renewal_figures($row, $first['item']) === null)) {
        // The first order or its line is gone: no order could be written for
        // a payment, so nothing is asked for. The store's own lack, never the
        // customer's failure: the row waits.
        pg_subscription_renewal_wait($row, 'order', lang('The subscription\'s first order or its line is missing.'), $now, $io);
        call_user_func($io['unlock'], $id);

        return 'waiting';
    }

    $left = pg_subscription_renewal_payments_left($row, $first['item'], isset($io['paid_count']) ? (int) call_user_func($io['paid_count'], $id) : 0);

    if ($left === 0) {
        // Every payment on the receipt was taken: the row ends instead of
        // being charged. Its status_ended event is written by the save; no
        // mail, the last payment was announced already.
        $moved = pg_subscription_transition_fields($row, 'ended', $now);

        if ($moved !== null) {
            unset($moved['status']);
            call_user_func($io['save'], $row, array('fields' => array_merge($moved, array('next_charge_at' => 0)), 'status' => 'ended', 'event' => 'status_ended', 'detail' => ''));
        }

        call_user_func($io['unlock'], $id);

        return 'ended';
    }

    $driver_row = pg_subscription_driver_row($row);
    $driver_row['order'] = $first['order'];

    if (isset($io['open'])) {
        $driver_row['card_ref'] = (string) call_user_func($io['open'], $row['card_ref'] ?? '');
    }

    $page_opened = isset($io['card_page_opened']) ? $io['card_page_opened'] : function ($id) {
        return false;
    };
    $others = isset($io['cards_elsewhere']) ? (array) call_user_func($io['cards_elsewhere'], $row) : array();

    // The customer went to the service's card page since the last payment: a
    // card found beside the stored one is the one they changed to. Those that
    // change with this one do not hold the replaced card back.
    if (call_user_func($page_opened, $id)) {
        $driver_row['card_page_opened'] = true;
        $following = pg_subscription_renewal_card_followers($others, $driver_row['card_ref'], false, $page_opened);
    } else {
        $following = array();
    }

    $driver_row['cards_elsewhere'] = array();

    foreach ($others as $other) {
        if (!in_array((int) $other['id'], $following, true)) {
            $driver_row['cards_elsewhere'][] = (string) $other['card_ref'];
        }
    }

    list($answer, $charged) = pg_subscription_renewal_charge($row, $driver_row, $now, $io);

    // An earlier run asked for another amount and was cut short: the money it
    // took is what this renewal records.
    if ($charged !== (int) $row['amount']) {
        $row['amount'] = $charged;
        $new_amount = $charged;
    }

    // The service does not take the site's keys, so no card was asked.
    if (pg_subscription_renewal_keys_refused($answer) !== '') {
        call_user_func($io['unlock'], $id);

        return 'waiting';
    }

    $outcome = pg_subscription_renewal_outcome($answer);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

    // The site's account at the service does not have the saved card: the row
    // waits for a new one, which the customer is asked for.
    if (($outcome === 'unsent') && pg_subscription_card_other_account($answer)) {
        $detail = (string) ($answer['error'] ?? '');
        $event_id = pg_subscription_card_unknown_wait($row, $detail, $io);
        call_user_func($io['unlock'], $id);

        if ($event_id > 0) {
            call_user_func($io['mail'], $id, $event_id, 'card_unknown', (string) $row['status'], (string) $row['status'], 0, $detail);
        }

        return 'waiting';
    }

    // The card was never asked: no try is counted and the date stays.
    if ($outcome === 'unsent') {
        pg_subscription_renewal_wait($row, !empty($answer['raw']['unreached']) ? 'unreached' : 'unsent', (string) ($answer['error'] ?? ''), $now, $io);
        call_user_func($io['unlock'], $id);

        return 'waiting';
    }

    $plan = pg_subscription_renewal_plan($row, $outcome, $answer, $now, $first['item'], $left === 1);

    if ($outcome === 'paid') {
        $plan['fields'] += pg_subscription_renewal_card_fields($answer, $driver_row['card_ref'], $io['seal']);
    }

    // Whatever the outcome, the charge asked for the new amount: a retry or
    // the service's later paid report must see the same one.
    if ($new_amount > 0) {
        $plan['fields']['amount'] = $new_amount;
    }

    // The row moves before the order is written: a run that ends inside the
    // order's completion leaves a row that is no longer due, never one that
    // is charged again.
    call_user_func($io['save'], $row, $plan);

    if (isset($plan['fields']['card_ref'], $io['card_follow'])) {
        if (($answer['raw']['stored_card'] ?? '') === 'gone') {
            $following = pg_subscription_renewal_card_followers($others, $driver_row['card_ref'], true, $page_opened);
        }

        foreach ($following as $other_id) {
            call_user_func($io['card_follow'], $other_id, $driver_row['card_ref'], array_intersect_key($plan['fields'], array('card_ref' => 1, 'card_last4' => 1)));
        }
    }

    $order_id = ($outcome === 'paid') ? (int) call_user_func($io['write_order'], $row, $first, $answer, $now) : 0;

    // The affiliate's recurring commission follows the paid renewal order.
    if (($order_id > 0) && isset($io['commission'])) {
        call_user_func($io['commission'], $row, $order_id);
    }

    if (($outcome === 'paid') && ($order_id <= 0)) {
        $plan['detail'] = pg_subscription_renewal_order_missing($id, $answer, $io);
    }

    $event_id = call_user_func($io['event'], $id, $plan['event'], $order_id, ($outcome === 'paid') ? (int) $row['amount'] : 0, $plan['detail']);

    if (in_array($outcome, array('paid', 'failed'), true)) {
        pg_subscription_renewal_sent_close($id, $io);
    }

    call_user_func($io['unlock'], $id);

    // After the lock is let go: the mail renders a page, and the row has
    // already moved.
    call_user_func($io['mail'], $id, (int) $event_id, $plan['event'], (string) $row['status'], pg_subscription_renewal_status_after($row, $plan), $order_id, $plan['detail']);

    return $outcome;
}

/**
 * The database and payment service behind pg_subscription_renewal_run_row().
 *
 * @return array
 */
function pg_subscription_renewal_io()
{
    return pg_subscription_renewal_ask_io() + array(
        'lock' => function ($id, $wait = 0) {
            return (int) db_value("SELECT GET_LOCK('" . e('pg_subscription_renewal_' . (int) $id) . "', " . (int) $wait . ")") === 1;
        },
        'unlock' => function ($id) {
            db_value("SELECT RELEASE_LOCK('" . e('pg_subscription_renewal_' . (int) $id) . "')");
        },
        'read' => function ($id) {
            return db_item("SELECT * FROM subscriptions WHERE id = '" . e((int) $id) . "'");
        },
        'due' => function ($now, $after_at, $after_id, $count) {
            $result = db_q(pg_subscription_renewal_due_sql(), array(pg_subscription_renewal_day_end($now), (int) $after_at, (int) $after_at, (int) $after_id, (int) $count));
            $rows = array();

            while ($result && ($found = mysqli_fetch_assoc($result))) {
                $rows[] = $found;
            }

            return $rows;
        },
        'unreadable' => 'pg_subscription_renewal_card_unreadable',
        'keys_missing' => 'pg_subscription_renewal_keys_missing',
        'card_page_opened' => function ($id) {
            return (string) db_value("SELECT kind FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind IN ('renewed', 'card_update_opened', 'card_moved'))
                ORDER BY id DESC LIMIT 1") === 'card_update_opened';
        },
        'cards_elsewhere' => 'pg_subscription_cards_elsewhere',
        'came_from' => function ($id, $driver) {
            return (int) db_value("SELECT COUNT(*) FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'card_moved') AND (detail LIKE '" . e($driver . ' > ') . "%')") > 0;
        },
        'card_follow' => 'pg_subscription_renewal_card_follow',
        'open' => 'pg_subscription_card_ref_open',
        'first_order' => 'pg_subscription_renewal_first_order',
        'charge' => function ($driver, $driver_row) {
            return pg_payment_call((string) $driver, 'charge_renewal', array($driver_row));
        },
        'seal' => 'pg_subscription_card_ref_seal',
        'write_order' => 'pg_subscription_renewal_order_write',
        'commission' => 'pg_subscription_renewal_commission_write',
        // Asked of the database: the run may have begun before the move. A run
        // that waited for the profiles in vain does not wait again at its
        // next row.
        'settled' => function () {
            static $settled = true;

            $settled = $settled && pg_base_move_settle('recurring_commission_profiles', null, true);

            return $settled;
        },
        'shop_on' => 'pg_subscription_renewal_shop_on',
        'save' => 'pg_subscription_renewal_save',
        'log' => function ($message) {
            log_activity($message, 'UNKNOWN');
        },
        'event' => function ($id, $kind, $order_id, $amount, $detail, $remote_event_id = '') {
            $event_id = pg_subscription_event_write($id, $kind, $order_id, $amount, $remote_event_id, $detail);

            // The last write of every road a charge is paid on. Only now do
            // the orders tell which product was left.
            if (($kind === 'renewed') && ($event_id > 0)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_change.php');
                pg_subscription_folder_access_changed($id, $order_id);

                if ((int) $order_id <= 0) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_skip.php');
                    pg_subscription_folder_access_skip_paid($id, $event_id);
                }
            }

            return $event_id;
        },
        'mail' => 'pg_subscription_mail_send',
        'paid_count' => function ($id) {
            return (int) db_value("SELECT COUNT(*) FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'renewed')");
        },
        // Whether a renewal of the row holds a payment: the event of a
        // confirmed one, or the order of the cron's own charge.
        'recorded' => function ($id, $transaction_id) {
            return (int) db_value("SELECT COUNT(*) FROM subscription_events AS e
                LEFT JOIN orders AS o ON o.id = e.order_id
                WHERE (e.subscription_id = '" . e((int) $id) . "') AND (e.kind = 'renewed')
                    AND ((e.remote_event_id = '" . e((string) $transaction_id) . "') OR (o.transaction_id = '" . e(mb_substr((string) $transaction_id, 0, 50)) . "'))") > 0;
        },
        'price_notice' => 'pg_subscription_price_notices',
        'notice_read' => function ($id) {
            // The SQL carries a placeholder: db_q() binds it (db_item()
            // would run the bare "?" and fail).
            $result = db_q(pg_subscription_price_notice_sql(true), array((int) $id));

            return $result ? mysqli_fetch_assoc($result) : null;
        },
        'today' => 'pg_subscription_price_today',
    );
}

/**
 * The first order and its line, what a renewal copies and the driver reads
 * (iyzico wants the buyer and the billing address). The line carries today
 * (pg_subscription_price_today()) with the last renewal order's line, what
 * pg_subscription_renewal_figures() splits the amount by.
 *
 * @param array       $row the subscriptions row
 * @param string|null $day Y-m-d of the charge, today when omitted
 * @return array|null order, item, vat (pg_subscription_vat_state(), or
 *                    pg_subscription_exemption_state() for one sold tax-exempt),
 *                    delivery (pg_subscription_address(), the place today's
 *                    tax stands for)
 */
function pg_subscription_renewal_first_order($row, $day = null)
{
    $page_column = pg_schema_has('orders', 'checkout_page_id');
    $currency_columns = (pg_order_charged_ready() ? ', charged_currency, charged_rate' : '')
        . (pg_schema_has('orders', 'market_id') ? ', market_id' : '');

    $order = db_item("SELECT
            id, reference_code, user_id, contact_id, payment_method, currency_code" . $currency_columns . ",
            billing_salutation, billing_first_name, billing_last_name, billing_company,
            billing_address_1, billing_address_2, billing_city, billing_state,
            billing_zip_code, billing_country, billing_phone_number, billing_fax_number,
            billing_email_address, custom_field_1, custom_field_2, po_number, opt_in, tax_exempt"
            . (pg_schema_has('orders', 'prices_include_tax') ? ', prices_include_tax' : '')
            . (pg_vat_order_ready() ? ', vat_id, vat_checked_at, vat_request_id' : '')
            . (pg_schema_has('orders', 'tax_number') ? ', tax_number, tax_office' : '')
            . ($page_column ? ', checkout_page_id' : '')
            . (pg_schema_has('orders', 'legal_acceptance') ? ', legal_acceptance' : '') . "
        FROM orders WHERE id = '" . e((int) $row['order_id']) . "'");

    $item = db_item("SELECT id, ship_to_id, product_id, product_name, quantity, price, tax_total, recurring_payment_period, recurring_start_date, recurring_number_of_payments"
            . (pg_schema_has('order_items', 'tax_rate') ? ', tax_rate' : '') . "
        FROM order_items
        WHERE (id = '" . e((int) $row['order_item_id']) . "') AND (order_id = '" . e((int) $row['order_id']) . "')");

    if (!$order || !$item) {
        return null;
    }

    $order = pg_tax_exempt_line_order($order, $item['tax_total']);
    $item['include_tax'] = (int) ($order['prices_include_tax'] ?? 0);
    $item['today'] = pg_subscription_price_today($row, $day ?? date('Y-m-d'));
    $item = pg_subscription_address_tax_places($row, $item);

    if ($item['today'] !== null) {
        $item['today']['last'] = pg_subscription_renewal_last_line($row);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $item = pg_subscription_line_own_item($row, $item);
    $vat = pg_subscription_vat_state($order, pg_subscription_vat_last((int) $row['id'])) ?? ($item['today']['exemption'] ?? null);

    if (isset($item['today']['free_rate'])) {
        $item['today']['charged_rate'] = $item['today'][
            pg_subscription_vat_charged_ended($row['amount'], pg_subscription_price_notices((int) $row['id']), date('Y-m-d')) ? 'taxed_rate' : 'free_rate'];
    }

    // Read with the tax: the parcel goes there whatever happens to the address
    // book entry while the payment service is asked.
    return array('order' => $order, 'item' => $item, 'vat' => $vat, 'delivery' => pg_subscription_address((int) $row['id']));
}

/**
 * The subscription's line on its last renewal order: the price and tax rate
 * its amount was charged at last.
 *
 * @param array $row the subscriptions row; with an own quantity only a line of
 *                   that quantity is its line
 * @return array|null price, quantity, tax_total, tax_rate and include_tax
 *                    (the renewal order's rule) when stored, tax_place (pg_subscription_address_tax_place()); null
 *                    before the first renewal
 */
function pg_subscription_renewal_last_line($row)
{
    $line = db_item("SELECT oi.price, oi.quantity, oi.tax_total, st.country, st.state" . (pg_schema_has('order_items', 'tax_rate') ? ', oi.tax_rate' : '')
            . (pg_schema_has('orders', 'prices_include_tax') ? ', (SELECT o.prices_include_tax FROM orders AS o WHERE o.id = oi.order_id) AS include_tax' : '') . "
        FROM subscription_events AS e
        INNER JOIN order_items AS oi ON oi.order_id = e.order_id
        LEFT JOIN ship_tos AS st ON (oi.ship_to_id > 0) AND (st.id = oi.ship_to_id)
        WHERE (e.subscription_id = '" . e((int) ($row['id'] ?? 0)) . "') AND (e.kind = 'renewed') AND (e.order_id > 0)
            AND (oi.product_id = '" . e((int) ($row['product_id'] ?? 0)) . "')" . (isset($row['quantity']) ? " AND (oi.quantity = '" . (int) $row['quantity'] . "')" : '') . "
        ORDER BY e.id DESC, oi.id ASC LIMIT 1");

    return $line ? $line + array('tax_place' => pg_subscription_address_tax_place($line)) : null;
}

/**
 * Writes the row's move, only when the row still holds the status and the
 * next_charge_at the run read, and the event of a status move.
 *
 * @param array $row  the subscriptions row as read
 * @param array $plan pg_subscription_renewal_plan()
 * @return bool true when the row moved
 */
function pg_subscription_renewal_save($row, $plan)
{
    $fields = $plan['fields'];

    if ($plan['status'] !== '') {
        $fields['status'] = $plan['status'];
    }

    $sets = array();

    foreach (array_keys($fields) as $column) {
        $sets[] = $column . ' = ?';
    }

    $params = array_values($fields);
    $params[] = (int) $row['id'];
    $params[] = (string) $row['status'];
    $params[] = (int) $row['next_charge_at'];

    $result = db_q("UPDATE subscriptions SET " . implode(', ', $sets) . "
        WHERE (id = ?) AND (status = ?) AND (next_charge_at = ?)", $params);

    if (!$result || (mysqli_affected_rows(db::$con) < 1)) {
        return false;
    }

    if ($plan['status'] !== '') {
        pg_subscription_event_write((int) $row['id'], 'status_' . $plan['status']);
    }

    // The last payment ends a subscription paid in full; its order is not
    // written yet, so the payments made cannot tell it here.
    if (($plan['status'] === 'ended') && (($plan['event'] ?? '') !== 'renewed')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

        pg_subscription_folder_access_end((int) $row['id']);
    }

    return true;
}

/**
 * The rate the renewal's line is charged at (order_items.tax_rate): the one
 * its figures were made at (pg_subscription_renewal_figures()); else the
 * first order's line rate when it was stored, which figures without a rate
 * keep; else the rate the renewal's own tax stands for. Pure.
 *
 * @param array $item    the first order's line (tax_rate when read, include_tax)
 * @param array $figures pg_subscription_renewal_figures() (subtotal, tax,
 *                       rate when known)
 * @return float
 */
function pg_subscription_renewal_line_rate($item, $figures)
{
    if (isset($figures['rate'])) {
        return (float) $figures['rate'];
    }

    if (isset($item['tax_rate']) && ($item['tax_rate'] !== '')) {
        return (float) $item['tax_rate'];
    }

    return pg_tax_line_rate(pg_line_amount_without_tax($item['include_tax'] ?? 0, (int) $figures['subtotal'] - (int) ($figures['discount'] ?? 0), (int) $figures['tax']), (int) $figures['tax']);
}

/**
 * The currency a renewal order is kept in: the first order's own (a
 * market's), else the one the subscription is charged in. A first order
 * without a currency was in the base of its day; once the store's base
 * currency is another one, only the subscription still names what its card
 * is charged. The base code stands for no currency of its own
 * (pg_order_charged_for()). Pure.
 *
 * @param array $row   the subscriptions row (currency)
 * @param array $order the first order (charged_currency when read)
 * @return string
 */
function pg_subscription_renewal_charged_code($row, $order)
{
    $code = pg_order_currency_code($order['charged_currency'] ?? '');

    return ($code !== '') ? $code : pg_order_currency_code($row['currency'] ?? '');
}

/**
 * The currency columns a renewal order is written with: the first order's
 * market and charged currency, and the rate of the renewal's own day as a
 * checkout seals one. The renewal is charged the subscription's amount,
 * which is in the first order's currency, so its order is kept in that
 * currency; what that amount is worth in the base currency follows the
 * renewal's day, so its invoice, ledger row and base-currency tax read the
 * rate of the date they carry. A rate of 0 (none known that day) is written
 * as it is, never the first order's rate. A column the first order was not
 * read with is left out. Pure.
 *
 * @param array      $order   the first order (pg_subscription_renewal_first_order())
 * @param array|null $charged pg_order_charged_for() of the renewal's
 *                            currency (pg_subscription_renewal_charged_code())
 *                            on the renewal's date
 * @return array column => value
 */
function pg_subscription_renewal_currency_columns($order, $charged)
{
    $columns = array();

    foreach (array('market_id', 'charged_currency', 'charged_rate') as $column) {
        if (!is_array($order) || !array_key_exists($column, $order) || ($order[$column] === null)) {
            continue;
        }

        if ($column === 'market_id') {
            $columns[$column] = (int) $order[$column];
        } elseif ($column === 'charged_currency') {
            $columns[$column] = ((string) $order[$column] !== '') ? (string) $order[$column] : (string) ($charged['currency'] ?? '');
        } elseif (is_array($charged) && isset($charged['rate'])) {
            $columns[$column] = (string) $charged['rate'];
        }
    }

    return $columns;
}

/**
 * The payment schedule a renewal order's line carries, the first order's:
 * the receipt and the order screens name the period of a recurring product
 * from the line. The start date is always a real one, no later than the
 * renewal: a line without it is read as starting the product's own number of
 * days after the order, so as not charged in it. Pure.
 *
 * @param array $item the first order's line
 * @param int   $now  the renewal's time
 * @return array column => value
 */
function pg_subscription_renewal_schedule_columns($item, $now)
{
    $today = date('Y-m-d', (int) $now);
    $start_date = (string) ($item['recurring_start_date'] ?? '');

    return array(
        'recurring_payment_period'     => (string) ($item['recurring_payment_period'] ?? ''),
        'recurring_number_of_payments' => (int) ($item['recurring_number_of_payments'] ?? 0),
        'recurring_start_date'         => (($start_date >= '1000-01-01') && ($start_date <= $today)) ? $start_date : $today,
    );
}

/**
 * The query that copies the first order's recipient to the renewal order,
 * with the method, whose handling and shipping days and excluded dates give
 * the ship date; one deleted since gives none, as for any order. The copy is
 * complete: the buyer's printed invoice and the app's order leave out a
 * recipient that is not, as an address nobody finished. Placeholders: the
 * renewal order, the recipient copied. Pure.
 *
 * @param bool $district ship_tos has the district column
 * @return string
 */
function pg_subscription_renewal_recipient_sql($district)
{
    $copied = 'ship_to_name, salutation, first_name, last_name, company, address_1, address_2, city, state, zip_code, country, phone_number, address_verified, address_type, shipping_method_id, shipping_method_code'
        . ($district ? ', district' : '');

    return "INSERT INTO ship_tos (order_id, complete, " . $copied . ")
        SELECT ?, 1, " . $copied . " FROM ship_tos WHERE id = ?";
}

/**
 * The query that copies the answers of the first order's line (its product
 * form: the grind, a gift note) and of the line's recipient (the shipping
 * form) to the renewal order, where the packer and the packing slip read
 * them. An uploaded file is shared: deleting one keeps a file another answer
 * holds. A subscription with answers of its own
 * (pg_subscription_line_answers()) copies the recipient's alone.
 * Placeholders: pg_subscription_renewal_answers_params(). Pure.
 *
 * @param bool $parts form_data has the part_product_id column
 * @return string
 */
function pg_subscription_renewal_answers_sql($parts)
{
    $part = $parts ? ', part_product_id' : '';

    return "INSERT INTO form_data (order_id, order_item_id, ship_to_id, form_field_id, data, file_id, quantity_number, name, type" . $part . ")
        SELECT ?, CASE WHEN order_item_id > 0 THEN ? ELSE 0 END, CASE WHEN ship_to_id > 0 THEN ? ELSE 0 END,
            form_field_id, data, file_id, quantity_number, name, type" . $part . "
        FROM form_data
        WHERE (order_item_id = ?) OR ((order_item_id = 0) AND (ship_to_id > 0) AND (ship_to_id = ?))
        ORDER BY id";
}

/**
 * The values of pg_subscription_renewal_answers_sql()'s placeholders. Pure.
 *
 * @param array $item       the first order's line (id, ship_to_id; answers
 *                          when the subscription has its own)
 * @param int   $order_id   the renewal order
 * @param int   $ship_to_id its recipient, 0 for none
 * @param int   $line_id    its line
 * @return array
 */
function pg_subscription_renewal_answers_params($item, $order_id, $ship_to_id, $line_id)
{
    // The first line's recipient was not copied: its answers have no place.
    $from = ((int) $ship_to_id > 0) ? (int) ($item['ship_to_id'] ?? 0) : 0;

    // No line has the number -1: with own answers the first line's stay.
    return array((int) $order_id, (int) $line_id, (int) $ship_to_id, isset($item['answers']) ? -1 : (int) $item['id'], $from);
}

/**
 * The buyer's tax details a renewal order takes over: the exemption its tax
 * is worked out with, and the VAT id with its check, which the receipt, the
 * invoice's reverse charge note and the API read on the order, the tax number
 * and office the first order was billed under, and whether its prices hold their tax, whatever the shop's setting is by now. A column
 * the first order was not read with is left out. Pure.
 *
 * @param array $order the first order (pg_subscription_renewal_tax_order())
 * @return array column => value
 */
function pg_subscription_renewal_tax_columns($order)
{
    $columns = array('tax_exempt' => empty($order['tax_exempt']) ? 0 : 1);

    if (array_key_exists('prices_include_tax', $order)) {
        $columns['prices_include_tax'] = empty($order['prices_include_tax']) ? 0 : 1;
    }

    // A number an erasure took is not handed on to another order.
    if (array_key_exists('vat_id', $order) && !pg_vat_id_erased($order['vat_id'])) {
        $columns['vat_id'] = (string) $order['vat_id'];
        $columns['vat_checked_at'] = (int) ($order['vat_checked_at'] ?? 0);
        $columns['vat_request_id'] = (string) ($order['vat_request_id'] ?? '');
    }

    // The number goes with the billing block it was given with. A first order
    // without one leaves it to the completion, which asks the contact card.
    if (array_key_exists('tax_number', $order)) {
        $columns['tax_number'] = (string) $order['tax_number'];
        $columns['tax_office'] = (string) ($order['tax_office'] ?? '');
    }

    return $columns;
}

/**
 * The member state a renewal's line is taxed in, as the checkout stores it
 * (order_items.tax_country): '' for an exempt or reverse charged line. Pure.
 *
 * @param array  $order        the first order (tax_exempt, vat_id)
 * @param int    $ship_to_id   0 for a line without a recipient
 * @param string $country      ISO code of the address that taxes the line
 * @param string $site_country ISO code of the seller
 * @param bool   $tax_on       pg_tax_switched_on()
 * @param string $date         Y-m-d
 * @return string
 */
function pg_subscription_renewal_tax_country($order, $ship_to_id, $country, $site_country, $tax_on, $date)
{
    $lines = pg_vat_reverse_charge_lines(
        array(array('rate' => 0, 'country' => $country, 'ship_to_id' => (int) $ship_to_id)),
        pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? '')),
        $site_country);

    return pg_tax_line_country($tax_on, false, $lines[0]['country'], $date);
}

/**
 * The language a renewal order speaks: the one its first order was placed
 * in, while the site still serves it. Pure.
 *
 * @param array    $order  the first order (legal_acceptance when read)
 * @param string[] $served pg_tr_served_languages()
 * @return string a language code, '' for the site's own
 */
function pg_subscription_renewal_language($order, array $served)
{
    return pg_order_legal_acceptance_read($order['legal_acceptance'] ?? null, '', 0, $served)['language'];
}

/**
 * Writes and completes the renewal order: the first order's customer and
 * billing columns, tax details and language, its line's product at the stored price with the answers
 * given for it, and the recipient's address when the line had one: the one
 * chosen for the subscription, else the first order's
 * (includes/fn/subscription_address.php). The order carries the account's
 * current e-mail address, so its receipt goes there. Completed through
 * pg_order_complete() as a payment service's message completes an order,
 * then invoiced when the store invoices paid orders.
 *
 * @param array $row    the subscriptions row
 * @param array $first  pg_subscription_renewal_first_order()
 * @param array $answer the paid answer
 * @param int   $now
 * @return int the order's id, 0 when it could not be written
 */
function pg_subscription_renewal_order_write($row, $first, $answer, $now)
{
    $order = pg_subscription_address_order($row, $first['order']);
    $item = $first['item'];
    $figures = pg_subscription_renewal_figures($row, $item);

    if ($figures === null) {
        return 0;
    }

    // The first order's contact may have been deleted since.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');
    $order['contact_id'] = pg_order_contact_there((int) $order['id']);

    // Without tax only while the buyer's VAT id or exemption holds for this amount.
    $order = pg_subscription_renewal_tax_order($order, $first['vat'] ?? null, $item['today']['rate'] ?? null, pg_subscription_renewal_line_rate($item, $figures));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');

    $columns = array(
        'status'         => 'incomplete',
        'reference_code' => generate_order_reference_code(),
        'user_id'        => (int) $order['user_id'],
        'contact_id'     => (int) $order['contact_id'],
        'currency_code'  => (string) $order['currency_code'],
        'opt_in'         => pg_order_opt_in_carried($order['opt_in'] ?? 0, $order['billing_email_address']),
    ) + pg_subscription_renewal_currency_columns($order, pg_order_charged_for(pg_subscription_renewal_charged_code($row, $order), $now));

    foreach (array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
        'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
        'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number') as $column) {
        $columns[$column] = (string) $order[$column];
    }

    if (pg_schema_has('orders', 'type')) {
        $columns['type'] = 'online';
    }

    $columns += pg_subscription_renewal_tax_columns($order);

    // Kept on the order: the invoice's, the shipping's and every later mail
    // read it there (pg_order_mail_lang()). No checkout showed it a document.
    $language = pg_subscription_renewal_language($order, pg_tr_served_languages());

    if (pg_schema_has('orders', 'legal_acceptance')) {
        $columns['legal_acceptance'] = pg_order_no_document_shown_json($now, $language);
    }

    if (!db_q("INSERT INTO orders (" . implode(', ', array_keys($columns)) . ")
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")", array_values($columns))) {
        return 0;
    }

    $order_id = (int) mysqli_insert_id(db::$con);
    $ship_to_id = 0;
    $answered = $item;
    $recipient = pg_subscription_address_write_recipient((int) $row['id'], $order_id, (int) $item['product_id'], $first['delivery'] ?? null);

    if ($recipient !== null) {
        $ship_to_id = $recipient['ship_to_id'];

        // The shipping form was answered for the first order's place: a note
        // for the courier there is wrong at another one.
        if (!$recipient['same_place']) {
            $answered['ship_to_id'] = 0;
        }
    } elseif ((int) $item['ship_to_id'] > 0) {
        if (db_q(pg_subscription_renewal_recipient_sql(pg_ship_to_district_ready()), array($order_id, (int) $item['ship_to_id']))) {
            $ship_to_id = (int) mysqli_insert_id(db::$con);
        }
    }

    $line = array(
        'order_id'     => $order_id,
        'ship_to_id'   => $ship_to_id,
        'product_id'   => (int) $item['product_id'],
        'product_name' => (string) $item['product_name'],
        'quantity'     => $figures['quantity'],
        'price'        => $figures['price'],
        'tax'          => (int) round($figures['tax'] / $figures['quantity']),
        'tax_total'    => $figures['tax'],
    ) + pg_subscription_renewal_schedule_columns($item, $now);

    // The rate the line is charged at, as the checkout stores it.
    if (pg_schema_has('order_items', 'tax_rate')) {
        $line['tax_rate'] = format_tax_rate(pg_subscription_renewal_line_rate($item, $figures));
    }

    // The address that taxes the line.
    $place = ($ship_to_id > 0) ? db_item("SELECT country, state FROM ship_tos WHERE id = '" . $ship_to_id . "'") : null;
    $place = ($ship_to_id > 0) ? array((string) ($place['country'] ?? ''), (string) ($place['state'] ?? '')) : array((string) $order['billing_country'], (string) $order['billing_state']);

    if (pg_schema_has('order_items', 'tax_country')) {
        $country = $place[0];
        $line['tax_country'] = pg_subscription_renewal_tax_country($order, $ship_to_id, $country, (string) pg_erp_store_country(), pg_tax_switched_on(), date('Y-m-d', (int) $now));
    }

    // And why it is charged none, taken anew like the member state.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

    if (pg_order_tax_reason_ready()) {
        $line['tax_reason'] = pg_order_tax_reason_renewal($order, (int) $item['product_id'], $ship_to_id, $place, pg_subscription_renewal_line_rate($item, $figures), date('Y-m-d', (int) $now));
    }

    db_q("INSERT INTO order_items (" . implode(', ', array_keys($line)) . ")
        VALUES (" . implode(', ', array_fill(0, count($line), '?')) . ")", array_values($line)) or output_error('Query failed.');
    $line_id = (int) mysqli_insert_id(db::$con);

    // A renewal is a sale of its own day: the zone's names as they are now.
    pg_order_line_tax_parts_save($order_id, array($line_id => array('rate' => pg_subscription_renewal_line_rate($item, $figures), 'place' => $place)),
        array($line_id => $figures['tax']), pg_order_money_step($order_id));

    db_q(pg_subscription_renewal_answers_sql(pg_schema_has('form_data', 'part_product_id')), pg_subscription_renewal_answers_params($answered, $order_id, $ship_to_id, $line_id)) or output_error('Query failed.');

    if (isset($item['answers'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

        pg_subscription_line_answers_write($item['answers'], $order_id, $line_id) or output_error('Query failed.');
    }

    $result = db_q(pg_order_lines_sql(), array((string) $order_id)) or output_error('Query failed.');
    $lines = array();

    while ($line = mysqli_fetch_assoc($result)) {
        $lines[] = $line;
    }

    $page_column = array_key_exists('checkout_page_id', $order);
    // In the order's language: without a checkout page the subject is lang()'s.
    $settings = pg_tr_in_language($language, function () use ($page_column, $order) {
        return pg_order_payment_page_settings(pg_order_checkout_page_row($page_column ? $order['checkout_page_id'] : 0));
    });

    $values = array(
        'payment_method'          => (string) $order['payment_method'],
        'subtotal'                => $figures['subtotal'],
        'discount'                => $figures['discount'] ?? 0,
        'tax'                     => $figures['tax'],
        'shipping'                => 0,
        'gift_card_discount'      => 0,
        'surcharge'               => 0,
        'total'                   => $figures['total'],
        'order_date'              => (int) $now,
        'user_id'                 => ((int) $order['user_id'] > 0) ? (int) $order['user_id'] : '',
        'last_modified_timestamp' => (int) $now,
        'transaction_id'          => mb_substr((string) ($answer['transaction_id'] ?? ''), 0, 50),
        'paid_at'                 => (int) $now,
    ) + pg_payment_provider_values($row['driver'] ?? '');

    if ($page_column) {
        $values['checkout_page_id'] = pg_order_checkout_page_id($order['checkout_page_id']);
    }

    $order_number = pg_order_complete($order_id, $values, array(), array(
        'lines'          => $lines,
        'order'          => array_intersect_key($order, array_flip(array(
            'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
            'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
            'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
            'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'))),
        'contact_id'     => (int) $order['contact_id'],
        'reference_code' => $columns['reference_code'],
        'receipt'        => $settings['receipt'],
        'renewal'        => true,
        'legal_acceptance' => array('language' => $language),
    ));

    if ($order_number === null) {
        return 0;
    }

    pg_erp_auto_invoice($order_id, 'order_paid');

    return $order_id;
}

/**
 * The affiliate commission a paid renewal order earns from its line's
 * recurring commission profile: the profile's affiliate code and amount, the
 * renewal order's id. Null when there is no profile, it is switched off, its
 * amount is nothing, there is no order, or the order already holds a
 * commission of the profile. Pure.
 *
 * @param array|null $profile recurring_commission_profiles row: id,
 *                            affiliate_code, amount (minor units), enabled
 * @param int        $order_id the renewal order
 * @param int        $written  commissions of the profile on that order
 * @return array|null affiliate_code, order_id, amount,
 *                    recurring_commission_profile_id
 */
function pg_subscription_renewal_commission_values($profile, $order_id, $written)
{
    if (!is_array($profile) || ((int) ($profile['enabled'] ?? 0) !== 1)
        || ((int) $order_id <= 0) || ((int) $written > 0)) {
        return null;
    }

    $amount = (int) round((float) ($profile['amount'] ?? 0));

    if (($amount <= 0) || ((string) ($profile['affiliate_code'] ?? '') === '') || ((int) ($profile['id'] ?? 0) <= 0)) {
        return null;
    }

    return array(
        'affiliate_code'                  => (string) $profile['affiliate_code'],
        'order_id'                        => (int) $order_id,
        'amount'                          => $amount,
        'recurring_commission_profile_id' => (int) $profile['id'],
    );
}

/**
 * Writes the pending affiliate commission of a paid renewal order from the
 * recurring commission profile of the subscription's line. The calendar job
 * (update_recurring_commissions()) skips these profiles, so one commission is
 * written per payment taken. Runs under the row's renewal lock.
 *
 * @param array $row      the subscriptions row
 * @param int   $order_id the renewal order, completed
 * @return bool true when a commission was written
 */
function pg_subscription_renewal_commission_write($row, $order_id)
{
    $order_id = (int) $order_id;
    $item_id = (int) ($row['order_item_id'] ?? 0);

    if (($order_id <= 0) || ($item_id <= 0)) {
        return false;
    }

    // A move of the base may have been opened while the order was written.
    pg_base_move_settle('recurring_commission_profiles', null, true);

    $result = db_q("SELECT id, affiliate_code, amount, enabled FROM recurring_commission_profiles
        WHERE (order_id = ?) AND (order_item_id = ?)
        ORDER BY id LIMIT 1", array((int) ($row['order_id'] ?? 0), $item_id));
    $profile = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($profile) || pg_subscription_renewal_is_own_order((string) $profile['affiliate_code'], $order_id)) {
        return false;
    }

    $result = db_q("SELECT COUNT(*) AS written FROM commissions
        WHERE (recurring_commission_profile_id = ?) AND (order_id = ?)", array((int) $profile['id'], $order_id));
    $count = $result ? mysqli_fetch_assoc($result) : null;
    $values = pg_subscription_renewal_commission_values($profile, $order_id, is_array($count) ? (int) $count['written'] : 1);

    if ($values === null) {
        return false;
    }

    return (bool) db_q("INSERT INTO commissions (
            reference_code, affiliate_code, order_id, amount, status,
            recurring_commission_profile_id, created_timestamp, last_modified_timestamp)
        VALUES (?, ?, ?, ?, 'pending', ?, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())",
        array((string) generate_commission_reference_code(), $values['affiliate_code'], $values['order_id'],
            $values['amount'], $values['recurring_commission_profile_id']));
}

/**
 * Whether a renewal order is its affiliate's own (pg_order_affiliate_rate_of()):
 * a profile written before own orders were refused earns nothing on it.
 *
 * @param string $affiliate_code
 * @param int    $order_id the renewal order
 * @return bool
 */
function pg_subscription_renewal_is_own_order($affiliate_code, $order_id)
{
    $affiliate = pg_order_affiliate_row($affiliate_code);
    $result = db_q("SELECT user_id, contact_id, billing_email_address FROM orders WHERE id = ?", array((int) $order_id));
    $order = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($affiliate) || !is_array($order)) {
        return false;
    }

    return pg_order_affiliate_rate_of($affiliate, array(
        'user_id'    => (int) $order['user_id'],
        'contact_id' => (int) $order['contact_id'],
        'email'      => (string) $order['billing_email_address'],
    )) === null;
}

/**
 * Whether a row waits for an outcome the service reports later: held
 * (next_charge_at 0) by a confirmation link, a pending or an unclear answer,
 * and still running, through this driver.
 *
 * @param array|null $row
 * @param string     $driver
 * @return bool
 */
function pg_subscription_renewal_is_held($row, $driver)
{
    return is_array($row)
        && in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true)
        && ((int) ($row['next_charge_at'] ?? -1) === 0)
        && ((string) ($row['driver'] ?? '') === (string) $driver);
}

/**
 * A renewal was paid and its order could not be written: the money was
 * taken, so the Site Log and the history name the payment for the staff.
 *
 * @param int   $id
 * @param array $answer the paid answer
 * @param array $io     log
 * @return string the event's detail
 */
function pg_subscription_renewal_order_missing($id, $answer, array $io)
{
    $payment = (string) ($answer['transaction_id'] ?? '');

    call_user_func($io['log'], pg_log_lang(array(
        'string' => 'Subscription {var:1} was renewed and paid, but its order could not be written. Payment: {var:2}',
        'vars'   => array((int) $id, $payment),
    )));

    return lang('Paid, but the renewal order could not be written.') . ' ' . $payment;
}

/**
 * A renewal the payment service reports as paid after the cron left the row
 * held: the customer confirmed the charge on the service's page (Stripe's
 * authentication_required), or a pending or unclear charge went through.
 * Written as the cron writes a paid renewal: the row moves on, the order,
 * the event, with the service's payment id as the event's remote id so a
 * second delivery is refused by the unique key. A row that waits for nothing
 * (the cron already took the payment off-session) is left alone; one still
 * due for this very charge, whose run was cut short, is written too.
 *
 * @param string $driver
 * @param int    $id     the subscription
 * @param array  $answer notify()'s paid answer (transaction_id, amount)
 * @param int    $now
 * @param array  $io     pg_subscription_renewal_io(); null for the real one
 * @return string paid, nothing, refused (the amount or the first order
 *                does not match), busy (a run holds the row, or the
 *                affiliates' profiles are not in the shop's new base
 *                currency yet: try again), unrecorded (the row no longer waits and no renewal holds
 *                this payment: staff must look at it)
 */
function pg_subscription_renewal_confirmed($driver, $id, $answer, $now, $io = null)
{
    $io = is_array($io) ? $io : pg_subscription_renewal_io();
    $id = (int) $id;

    if (($id <= 0) || !call_user_func($io['lock'], $id, 10)) {
        return ($id <= 0) ? 'nothing' : 'busy';
    }

    $row = call_user_func($io['read'], $id);
    $about = pg_subscription_renewal_message_about($answer, $row, $io);

    if ($about === 'foreign') {
        call_user_func($io['unlock'], $id);

        return 'nothing';
    }

    if (($about !== 'held') || !pg_subscription_renewal_awaits($row, $driver, $io)) {
        // A payment of this driver's row that no renewal holds: the row was
        // cancelled while it waited for the customer's confirmation, and the
        // customer confirmed afterwards. The cron's own paid charge is held
        // by its order, written before this lock was let go.
        $transaction_id = (string) ($answer['transaction_id'] ?? '');
        // The same for one of the service it moved away from meanwhile.
        $unrecorded = is_array($row)
            && (((string) ($row['driver'] ?? '') === (string) $driver) || (isset($io['came_from']) && call_user_func($io['came_from'], $id, (string) $driver)))
            && ($transaction_id !== '') && isset($io['recorded'])
            && !call_user_func($io['recorded'], $id, $transaction_id);
        call_user_func($io['unlock'], $id);

        return $unrecorded ? 'unrecorded' : 'nothing';
    }

    $first = call_user_func($io['first_order'], $row);

    if (((int) ($answer['amount'] ?? -1) !== (int) $row['amount']) || !is_array($first) || !isset($first['order'], $first['item'])
        || (pg_subscription_renewal_figures($row, $first['item']) === null)) {
        call_user_func($io['unlock'], $id);

        return 'refused';
    }

    // While the shop moves to another base currency the affiliate's profile
    // may still hold its old amount. Nothing is written before it is
    // converted: the service sends the message again.
    if (isset($io['settled']) && !call_user_func($io['settled'])) {
        call_user_func($io['unlock'], $id);

        return 'busy';
    }

    $left = pg_subscription_renewal_payments_left($row, $first['item'], isset($io['paid_count']) ? (int) call_user_func($io['paid_count'], $id) : 0);
    // The money was taken: a row already past its number ends with it.
    $plan = pg_subscription_renewal_plan($row, 'paid', $answer, $now, $first['item'], ($left === 0) || ($left === 1));

    if (isset($io['open'], $io['seal'])) {
        $plan['fields'] += pg_subscription_renewal_card_fields($answer, (string) call_user_func($io['open'], $row['card_ref'] ?? ''), $io['seal']);
    }

    call_user_func($io['save'], $row, $plan);

    $order_id = (int) call_user_func($io['write_order'], $row, $first, $answer, $now);

    if (($order_id > 0) && isset($io['commission'])) {
        call_user_func($io['commission'], $row, $order_id);
    }

    $detail = ($order_id > 0) ? '' : pg_subscription_renewal_order_missing($id, $answer, $io);
    $event_id = call_user_func($io['event'], $id, 'renewed', $order_id, (int) $row['amount'], $detail, (string) ($answer['transaction_id'] ?? ''));
    pg_subscription_renewal_sent_close($id, $io);
    call_user_func($io['unlock'], $id);
    call_user_func($io['mail'], $id, (int) $event_id, 'renewed', (string) $row['status'], pg_subscription_renewal_status_after($row, $plan), $order_id, '');

    return 'paid';
}

/**
 * A renewal the payment service reports as failed after the cron left the
 * row held: the customer failed the confirmation, or a pending or unclear
 * charge was refused. The held row goes on the 1/3/7 ladder at once, as a
 * failure the cron met itself would (the last step ends it). A row that is
 * not held (the cron met the failure itself and has moved it) is left alone.
 *
 * @param string $driver
 * @param int    $id     the subscription
 * @param array  $answer notify()'s answer (error: the service's words)
 * @param int    $now
 * @param array  $io     pg_subscription_renewal_io(); null for the real one
 * @return string failed, nothing, busy (a run holds the row: try again)
 */
function pg_subscription_renewal_held_failed($driver, $id, $answer, $now, $io = null)
{
    $io = is_array($io) ? $io : pg_subscription_renewal_io();
    $id = (int) $id;

    if (($id <= 0) || !call_user_func($io['lock'], $id, 10)) {
        return ($id <= 0) ? 'nothing' : 'busy';
    }

    $row = call_user_func($io['read'], $id);

    if (!pg_subscription_renewal_awaits($row, $driver, $io) || (pg_subscription_renewal_message_about($answer, $row, $io) !== 'held')) {
        call_user_func($io['unlock'], $id);

        return 'nothing';
    }

    $plan = pg_subscription_renewal_plan($row, 'failed', $answer, $now);

    call_user_func($io['save'], $row, $plan);
    $event_id = call_user_func($io['event'], $id, $plan['event'], 0, 0, $plan['detail']);
    pg_subscription_renewal_sent_close($id, $io);
    call_user_func($io['unlock'], $id);
    call_user_func($io['mail'], $id, (int) $event_id, $plan['event'], (string) $row['status'], pg_subscription_renewal_status_after($row, $plan), 0, $plan['detail']);

    return 'failed';
}

/**
 * How many days a held renewal waits for an outcome before the row ends:
 * the gap of the ladder's last retry.
 *
 * @return int
 */
function pg_subscription_renewal_hold_days()
{
    return 7;
}

/**
 * The query of the held rows whose wait is over, measured from the latest
 * event that held them (no column keeps the hold's time). Two
 * placeholders: the hold's latest time, and how many rows.
 *
 * @return string
 */
function pg_subscription_renewal_held_sql()
{
    return "SELECT s.id FROM subscriptions AS s
        WHERE s.status IN ('active', 'past_due') AND s.next_charge_at = 0
            AND (SELECT MAX(e.created_at) FROM subscription_events AS e
                WHERE (e.subscription_id = s.id) AND (e.kind IN ('confirm_needed', 'renewal_pending', 'renewal_unclear'))) <= ?
        ORDER BY s.id ASC
        LIMIT ?";
}

/**
 * The end of a held row no outcome came for: ended as the ladder's last
 * step ends a row, with its event (the cancelled mail, the webhook). Pure.
 *
 * @param array $row the subscriptions row as read
 * @param int   $now
 * @return array|null as pg_subscription_renewal_plan(); null when the row
 *                    cannot end
 */
function pg_subscription_renewal_hold_end_plan($row, $now)
{
    $moved = pg_subscription_transition_fields($row, 'ended', $now);

    if ($moved === null) {
        return null;
    }

    unset($moved['status']);
    $moved['next_charge_at'] = 0;

    return array(
        'fields' => $moved,
        'status' => 'ended',
        'event'  => 'renewal_failed',
        'detail' => lang('No outcome of the renewal payment came within 7 days.'),
    );
}

/**
 * Ends one held row whose wait is over, under the renewal lock.
 *
 * @param int   $id
 * @param int   $now
 * @param array $io pg_subscription_renewal_io()
 * @return string ended, or skipped (another run holds it, or it is no
 *                longer held)
 */
function pg_subscription_renewal_hold_end_row($id, $now, array $io)
{
    $id = (int) $id;

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    $row = call_user_func($io['read'], $id);
    $plan = pg_subscription_renewal_is_held($row, (string) ($row['driver'] ?? '')) ? pg_subscription_renewal_hold_end_plan($row, $now) : null;

    if (($plan === null) || !call_user_func($io['save'], $row, $plan)) {
        call_user_func($io['unlock'], $id);

        return 'skipped';
    }

    $event_id = call_user_func($io['event'], $id, $plan['event'], 0, 0, $plan['detail']);
    call_user_func($io['unlock'], $id);
    call_user_func($io['mail'], $id, (int) $event_id, $plan['event'], (string) $row['status'], 'ended', 0, $plan['detail']);

    return 'ended';
}

/**
 * Ends the held rows whose wait is over, at most $limit a run.
 *
 * @param int   $now
 * @param array $io
 * @param int   $limit
 * @return int the rows ended
 */
function pg_subscription_renewal_holds_run($now, array $io, $limit = 200)
{
    $ended = 0;
    $seen = array();
    $before = (int) $now - (pg_subscription_renewal_hold_days() * 86400);

    while (count($seen) < $limit) {
        $result = db_q(pg_subscription_renewal_held_sql(), array($before, (int) min(25, $limit - count($seen))));
        $ids = array();

        while ($result && ($found = mysqli_fetch_assoc($result))) {
            $ids[] = (int) $found['id'];
        }

        // A row that could not be ended comes back in the next batch.
        $ids = array_values(array_diff($ids, $seen));

        if (!$ids) {
            break;
        }

        foreach ($ids as $id) {
            $seen[] = $id;
            $ended += (pg_subscription_renewal_hold_end_row($id, $now, $io) === 'ended') ? 1 : 0;
        }
    }

    return $ended;
}

/* ---------------------------------------------------------------------------
   The run
   --------------------------------------------------------------------------- */

/**
 * Charges the subscriptions that are due, in batches, for at most $limit
 * rows (left: the job comes back in a minute for the rest). A row that waits for
 * a key stays due and is the oldest at every run: it is passed over without
 * counting towards the limit, and the walk goes on past the limit so that
 * every one of them is counted. A service that refused the site's keys once,
 * or was not reached or gave no answer three times in a row, is not asked
 * again in this run. The rows held without an answer come first: the service is asked about
 * their charge before anything else is charged.
 *
 * @param int   $now
 * @param int   $limit
 * @param array $io pg_subscription_renewal_io()
 * @return array outcome => count, done: the rows tried, left: the due rows
 *               past the limit, waits: driver =>
 *               reason => count of the waiting rows ('' for the card reason),
 *               again: driver => reason => true when one of them waited on an
 *               earlier day too, unanswered: driver => ids of the held rows
 *               whose charge the service said nothing about
 */
function pg_subscription_renewals_charge_due($now, $limit, array $io)
{
    $counts = array('paid' => 0, 'failed' => 0, 'confirm' => 0, 'pending' => 0, 'unclear' => 0, 'refused' => 0, 'skipped' => 0, 'ended' => 0, 'waiting' => 0, 'done' => 0, 'left' => 0, 'waits' => array(), 'again' => array(), 'unanswered' => array());
    $after_at = 0;
    $after_id = 0;
    $refused = array();
    $keys = '';
    $waited = array();
    $unreached = array();
    $silent = false;
    $charge = $io['charge'];

    if (isset($io['held'])) {
        $counts['unanswered'] = pg_subscription_renewals_ask_held($now, $io);
    }

    $io['waited'] = function ($reason, $again) use (&$waited) {
        $waited = array($reason, $again);
    };

    $io['charge'] = function ($driver, $driver_row) use ($charge, &$refused, &$keys, &$silent) {
        $answer = call_user_func($charge, $driver, $driver_row);
        $silent = pg_subscription_renewal_silent($answer);
        $keys = pg_subscription_renewal_keys_refused($answer);

        if ($keys === 'refused') {
            $refused[(string) $driver] = true;
        }

        return $answer;
    };

    $wait = function ($driver, $reason) use (&$counts) {
        $driver = ($reason === 'card') ? '' : $driver;
        $counts['waiting']++;
        $counts['waits'][$driver][$reason] = ($counts['waits'][$driver][$reason] ?? 0) + 1;
    };

    // Each batch starts after the last row read, so a row a run could not
    // move (held by another run, or its update lost) is not tried twice.
    while ($rows = call_user_func($io['due'], $now, $after_at, $after_id, 25)) {
        foreach ($rows as $found) {
            $after_at = (int) $found['next_charge_at'];
            $after_id = (int) $found['id'];

            $driver = (string) ($found['driver'] ?? '');
            $reason = pg_subscription_renewal_wait_reason($found, $io);

            if (($reason === '') && isset($refused[$driver])) {
                $reason = 'refused';
            } elseif (($reason === '') && (($unreached[$driver] ?? 0) >= 3)) {
                $reason = 'unreached';
            }

            if ($reason !== '') {
                $wait($driver, $reason);
                continue;
            }

            if ($counts['done'] >= $limit) {
                $counts['left']++;
                continue;
            }

            $keys = '';
            $waited = array();
            $silent = false;
            $outcome = pg_subscription_renewal_run_row($after_id, $now, $io);

            if ($outcome === 'closed') {
                break 2;
            }

            // Charges sent into the silence would each be held for an answer.
            $unreached[$driver] = ($silent || (($waited[0] ?? '') === 'unreached')) ? ($unreached[$driver] ?? 0) + 1 : 0;

            if ($waited !== array()) {
                $wait($driver, $waited[0]);
                $counts['again'][$driver][$waited[0]] = $waited[1] || !empty($counts['again'][$driver][$waited[0]]);
                continue;
            }

            if (($outcome === 'waiting') && ($keys !== '')) {
                $wait($driver, 'refused');
                continue;
            }

            // Waiting without an answer: the row changed since it was listed.
            $counts[($outcome === 'waiting') ? 'skipped' : $outcome]++;
            $counts['done']++;
        }
    }

    // A run that moved no row would find the same ones a minute later.
    if ($counts['done'] === $counts['skipped']) {
        $counts['left'] = 0;
    }

    return $counts;
}

/**
 * Whether the shop is on now, asked of the database: the switch may have been
 * moved after the run read the site's settings.
 *
 * @return bool
 */
function pg_subscription_renewal_shop_on()
{
    $on = db_value("SELECT ecommerce FROM config LIMIT 1");

    return is_scalar($on) ? ((int) $on === 1) : !pg_shop_off();
}

/**
 * The daily run: the VAT ids behind the charges of the next days, the tax
 * exemptions that hold again on the day their tax was told for, the due
 * charges, a staff alert for each reason renewals wait for, the held rows
 * whose wait is over and the price notices. While the shop is switched off
 * nothing is charged: pg_subscription_renewals_shop_off_run().
 *
 * @param int $now
 * @param int $limit
 * @return array pg_subscription_renewals_charge_due(); empty when the
 *               subscriptions tables are not there
 */
function pg_subscription_renewals_run($now, $limit = 200)
{
    if (!pg_subscriptions_ready()) {
        return array();
    }

    $io = pg_subscription_renewal_io();

    if (!pg_subscription_renewal_shop_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_shop_off.php');

        return pg_subscription_renewals_shop_off_run($now, $io, $limit);
    }

    pg_subscription_vat_daily($now, $io);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_exemption.php');
    pg_subscription_exemptions_run($now, $io);
    pg_subscription_card_moves_run($now);
    $counts = pg_subscription_renewals_charge_due($now, $limit, $io);

    foreach ($counts['waits'] as $driver => $reasons) {
        foreach ($reasons as $reason => $waiting) {
            // One day without an answer is not worth a word: the next run asks
            // again.
            if (in_array($reason, array('unreached', 'unsent', 'order'), true) && empty($counts['again'][$driver][$reason])) {
                continue;
            }

            $line = pg_subscription_renewals_waiting_line($waiting, $reason, (string) $driver);

            // Each reason is told on its own: keys that go missing in the
            // week after another alert are not kept back by it.
            pg_ops_alert('renewals_waiting', $line, ($reason === 'card') ? '' : $reason . ':' . $driver);

            // With the alerts switched off the Site Log is the only place
            // that says why nothing is charged.
            if (!pg_ops_alerts_enabled()) {
                log_activity($line, 'SYSTEM');
            }
        }
    }

    pg_subscription_renewals_unanswered_alert($counts['unanswered']);

    // A held renewal no outcome came for ends as the ladder's last step does.
    $counts['ended'] += pg_subscription_renewal_holds_run($now, $io, $limit);

    // A row whose service refused the keys, or was not reached, waits like one
    // without them.
    $io['keys_missing'] = function ($driver) use ($counts) {
        return isset($counts['waits'][$driver]['refused']) || isset($counts['waits'][$driver]['unreached']) || pg_subscription_renewal_keys_missing($driver);
    };

    pg_subscription_price_notices_run($now, $io);

    if ($counts['done'] > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Subscription renewals: {var:1} paid, {var:2} failed, {var:3} waiting for the customer, {var:4} waiting for the payment service.',
            'vars'   => array($counts['paid'], $counts['failed'] + $counts['refused'], $counts['confirm'], $counts['pending'] + $counts['unclear']),
        )), 'UNKNOWN');
    }

    return $counts;
}

/* ---------------------------------------------------------------------------
   Mails
   --------------------------------------------------------------------------- */

/**
 * The campaign profile action an event of a subscription mails through.
 * A failure that ends the ladder says the subscription stopped; a row that
 * is ended after it was cancelled has been told already. Pure.
 *
 * @param string $event         subscription_events.kind
 * @param string $status_before the status the row had
 * @param string $status_after  the status the event left it in
 * @return string subscription_renewed, subscription_failed,
 *                subscription_cancelled, subscription_price_changed,
 *                subscription_updated, or ''
 *                for no mail
 */
function pg_subscription_mail_action($event, $status_before, $status_after)
{
    switch ((string) $event) {
        case 'renewed':
            return 'subscription_renewed';

        case 'renewal_failed':
            return ((string) $status_after === 'ended') ? 'subscription_cancelled' : 'subscription_failed';

        case 'confirm_needed':
        case 'card_unknown':
            return 'subscription_failed';

        case 'status_cancelled':
            return 'subscription_cancelled';

        case 'status_ended':
            return ((string) $status_before === 'cancelled') ? '' : 'subscription_cancelled';

        case 'price_notice':
            return 'subscription_price_changed';

        case 'changed':
        case 'charge_moved':
            return 'subscription_updated';
    }

    return '';
}

/**
 * The mail-merge fields of a subscription mail, every one always passed (empty
 * when unknown) so a [[...||...]] block takes its else part. Pure but for the
 * site's number separators.
 *
 * @param array $row     the subscriptions row
 * @param array $context product_name, order_number (the renewal order),
 *                       confirm_url, card_url
 * @return array name, data, type
 */
function pg_subscription_mail_fields($row, $context)
{
    // The stored date outlives the last charge: a row cancelled with a payment
    // due is never charged on it.
    $next = pg_subscription_operator_next_charge($row);
    $amount = (int) ($row['amount'] ?? 0);
    $currency = (string) ($row['currency'] ?? '');

    return array(
        array('name' => 'subscription_product', 'data' => (string) ($context['product_name'] ?? ''), 'type' => ''),
        array('name' => 'subscription_quantity', 'data' => ((int) ($context['quantity'] ?? 0) > 0) ? (string) (int) $context['quantity'] : '', 'type' => ''),
        array('name' => 'subscription_amount', 'data' => ($amount > 0) ? trim(pg_money_figure($amount / 100, $currency) . ' ' . $currency) : '', 'type' => ''),
        array('name' => 'subscription_next_date', 'data' => ($next > 0) ? date('Y-m-d', $next) : '', 'type' => 'date'),
        array('name' => 'subscription_card_url', 'data' => (string) ($context['card_url'] ?? ''), 'type' => ''),
        array('name' => 'subscription_confirm_url', 'data' => (string) ($context['confirm_url'] ?? ''), 'type' => ''),
        array('name' => 'order_number', 'data' => (string) ($context['order_number'] ?? ''), 'type' => ''),
    );
}

/**
 * How long a card update link from a mail stays open: past the last step of
 * the 1/3/7 ladder.
 *
 * @return int seconds
 */
function pg_subscription_card_link_ttl()
{
    return 2592000;
}

/**
 * The signature of a card update link. Its own prefix keeps it apart from any
 * other HMAC made with the same key.
 *
 * @param int    $id        the subscription
 * @param int    $issued_at
 * @param string $key
 * @return string 64 hex characters, '' when any part is missing
 */
function pg_subscription_card_token($id, $issued_at, $key)
{
    if (((int) $id <= 0) || ((int) $issued_at <= 0) || ((string) $key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'subscription-card:' . (int) $id . ':' . (int) $issued_at, (string) $key);
}

/**
 * The card update link a mail carries (subscription_card.php): the page
 * behind it opens in the language the mail is written in.
 *
 * @param int $id
 * @param int $now
 * @return string '' without the site's key
 */
function pg_subscription_card_url($id, $now)
{
    $token = pg_subscription_card_token($id, $now, pg_encryption_key_own());

    if ($token === '') {
        return '';
    }

    $base = defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '';

    $url = $base . '/subscription_card.php?s=' . (int) $id . '&t=' . (int) $now . '&k=' . $token;

    return pg_tr_script_url($url, pg_auto_campaign_translated() ? pg_tr_language() : '');
}

/**
 * What a card update link can do now. Pure.
 *
 * invalid: not a link of this form, a signature that does not match, or
 *          issued more than five minutes ahead of this clock;
 * expired: older than pg_subscription_card_link_ttl();
 * closed:  the subscription no longer runs;
 * open:    the button may send the customer to the payment service.
 *
 * @param array  $source   $_GET or $_POST
 * @param string $key
 * @param array|null $row  the subscriptions row the link names
 * @param int    $now
 * @return string
 */
function pg_subscription_card_link_state($source, $key, $row, $now)
{
    $id = is_array($source) ? ($source['s'] ?? null) : null;
    $issued_at = is_array($source) ? ($source['t'] ?? null) : null;
    $token = is_array($source) ? ($source['k'] ?? null) : null;

    if (!is_string($id) || !is_string($issued_at) || !is_string($token)
        || (preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1)
        || (preg_match('/^[1-9][0-9]{0,10}$/', $issued_at) !== 1)
        || (preg_match('/^[0-9a-f]{64}$/', $token) !== 1)) {
        return 'invalid';
    }

    $expected = pg_subscription_card_token((int) $id, (int) $issued_at, $key);

    if (($expected === '') || !hash_equals($expected, $token) || ((int) $issued_at > (int) $now + 300)) {
        return 'invalid';
    }

    if ((int) $now > (int) $issued_at + pg_subscription_card_link_ttl()) {
        return 'expired';
    }

    if (!is_array($row) || ((int) ($row['id'] ?? 0) !== (int) $id)
        || !in_array((string) ($row['status'] ?? ''), array('active', 'past_due', 'paused'), true)) {
        return 'closed';
    }

    return 'open';
}

/**
 * The order whose language the mail of a subscription event is written in:
 * the renewal order it is about, else the subscription's last renewal order,
 * else its first one. A last order that keeps no language the site serves (a
 * renewal written before renewal orders copied it) gives way to the first.
 *
 * @param array $row      the subscriptions row
 * @param int   $order_id the renewal order of the event, 0 for none
 * @return int
 */
function pg_subscription_mail_order_id($row, $order_id)
{
    if ((int) $order_id > 0) {
        return (int) $order_id;
    }

    $last = (int) db_value("SELECT order_id FROM subscription_events
        WHERE (subscription_id = '" . e((int) $row['id']) . "') AND (kind = 'renewed') AND (order_id > 0)
        ORDER BY id DESC LIMIT 1");

    return (($last > 0) && (pg_auto_campaign_order_language($last) !== '')) ? $last : (int) $row['order_id'];
}

/**
 * Starts the mail of a subscription event through the campaign profiles of
 * its action (create_auto_email_campaigns()), and the flows that start on a
 * price change or a change (pg_subscription_flow_announce()). Only an event
 * that was written mails: a webhook delivered twice writes no second event, so
 * the customer gets one mail per event. With no enabled profile for the action
 * nothing is sent. A failure here never stops the renewal that called it.
 *
 * The fields are worded inside create_auto_email_campaigns(), which holds the
 * language of the order named to it: never that of the job, the staff or the
 * API call that caused the event.
 *
 * @param int    $id            the subscription
 * @param int    $event_id      the event's id, 0 when it was not written
 * @param string $event         its kind
 * @param string $status_before
 * @param string $status_after
 * @param int    $order_id      the renewal order, 0 for none
 * @param string $detail        the event's detail (the confirmation link)
 * @return bool true when the profiles were asked
 */
function pg_subscription_mail_send($id, $event_id, $event, $status_before, $status_after, $order_id = 0, $detail = '')
{
    // Every written subscription event passes here, from the status writer
    // and both renewal paths, so the webhook goes out from the same place:
    // once per event, a webhook delivered twice included.
    if ((int) $event_id > 0) {
        pg_subscription_announce($id, $event, $status_before, $status_after, $order_id);
    }

    $action = pg_subscription_mail_action($event, $status_before, $status_after);

    if (((int) $event_id <= 0) || ($action === '')) {
        return false;
    }

    try {
        $row = db_item(pg_subscription_with_skip_facts_sql($id));
        $first = $row ? pg_subscription_renewal_first_order($row) : null;

        if (!$first) {
            return false;
        }

        $email = pg_subscription_account_email($row);
        $context = array(
            'product_name' => (string) db_value("SELECT " . pg_subscription_product_name_sql() . "
                FROM subscriptions AS s
                LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
                LEFT JOIN products AS p ON p.id = s.product_id
                WHERE s.id = '" . e((int) $id) . "'"),
            'quantity'     => (int) ($first['item']['quantity'] ?? 0),
            'order_number' => ((int) $order_id > 0) ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . e((int) $order_id) . "'") : '',
            'confirm_url'  => ((string) $event === 'confirm_needed') ? (string) $detail : '',
        );

        unset($row['card_ref']);

        $notice = null;
        $unless_named = array();

        if ($action === 'subscription_price_changed') {
            $row['vat_id'] = (string) ($first['vat']['id'] ?? '');
            $notice = db_item("SELECT amount, detail FROM subscription_events WHERE id = '" . e((int) $event_id) . "'");
            $unless_named = array('subscription_change_reason');
        } elseif ($action === 'subscription_updated') {
            $row['vat_id'] = (string) ($first['vat']['id'] ?? '');
            $unless_named = array('subscription_change_reason');
        } elseif ($action === 'subscription_failed') {
            $unless_named = array('subscription_card_reason');
        }

        // The day told before, said in every text about it.
        $moved = ((string) $event === 'charge_moved') ? (string) $detail : '';

        $fields = function () use ($row, $context, $action, $notice, $moved, $event) {
            $context['product_name'] = (string) pg_tr_data_text($context['product_name']);
            $context['card_url'] = ($action === 'subscription_failed') ? pg_subscription_card_url((int) $row['id'], time()) : '';

            // The amount a new one follows is the one charged until its date.
            $shown = ($action === 'subscription_price_changed')
                ? array('amount' => pg_subscription_price_before($row, pg_subscription_price_notices((int) $row['id']))) + $row : $row;

            // Beside its date stands what is charged on it, a told increase
            // included.
            if ($action === 'subscription_updated') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');

                $row += (array) call_user_func(pg_subscription_change_io()['read'], (int) $row['id']);
                $shown = array('amount' => pg_subscription_change_due($row)) + $row;
            }

            if ($action === 'subscription_updated') {
                return array_merge(pg_subscription_mail_fields($shown, $context), pg_subscription_change_mail_fields($row, $moved));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

            return array_merge(
                pg_subscription_mail_fields($shown, $context),
                ($action === 'subscription_price_changed') ? pg_subscription_price_mail_fields($row, $notice) : array(),
                ($action === 'subscription_failed')
                    ? array(array('name' => 'subscription_card_reason', 'data' => ((string) $event === 'card_unknown') ? pg_subscription_card_unknown_text() : '', 'type' => ''))
                    : array()
            );
        };

        pg_subscription_flow_announce($id, $event_id, $event, $action, $status_before, $order_id, $notice, $moved);

        create_auto_email_campaigns(array(
            'action'        => $action,
            'order_id'      => pg_subscription_mail_order_id($row, $order_id),
            'contact_id'    => $first['order']['contact_id'],
            'record'        => array('orders', (int) $first['order']['id']),
            'email_address' => ($email !== '') ? $email : $first['order']['billing_email_address'],
            'email_address_first' => ($email !== ''),
            'fields'        => $fields,
            'unless_named'  => $unless_named,
            'data'          => function () use ($row) { return array('subscription' => $row); },
        ));
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The e-mail of subscription {var:1} could not be prepared: {var:2}',
            'vars'   => array((int) $id, $exception->getMessage()),
        )), 'UNKNOWN');

        return false;
    }

    return true;
}

/* ---------------------------------------------------------------------------
   Webhooks
   --------------------------------------------------------------------------- */

/**
 * The webhook event a subscription event is announced as. A row paid again
 * after a failure is told by its renewed event; the end of a row is not
 * announced (the failure that ended the ladder or the cancel already was).
 * Pure.
 *
 * @param string $event         subscription_events.kind
 * @param string $status_before
 * @param string $status_after
 * @return string a subscription.* name, '' for none
 */
function pg_subscription_webhook_event($event, $status_before, $status_after)
{
    switch ((string) $event) {
        case 'renewed':
            return 'subscription.renewed';

        case 'renewal_failed':
        case 'confirm_needed':
            return 'subscription.failed';

        case 'status_paused':
            return 'subscription.paused';

        case 'status_active':
            return ((string) $status_before === 'paused') ? 'subscription.resumed' : '';

        case 'status_cancelled':
            return 'subscription.cancelled';

        case 'skipped':
            return 'subscription.skipped';

        case 'skip_taken_back':
            return 'subscription.skip_taken_back';
    }

    return '';
}

/**
 * The payload of a subscription.* event: the identifiers, the move and the
 * money, and the single values a subscription mail fills (product_name,
 * order_number of the renewal order), and a price change told but not charged
 * yet (new_amount from new_amount_date on); never the card token, the card or
 * confirm links or the payment service's ids. Pure.
 *
 * @param array  $row           the subscriptions row after the event, with
 *                              product_name, order_number and price_pending
 *                              (pg_subscription_price_pending()) when read
 * @param int    $contact_id    the customer record of the row's account, 0
 *                              for none
 * @param string $event         subscription_events.kind
 * @param string $status_before
 * @param int    $order_id      the renewal order, 0 for none
 * @param int|null $now         null is the current time
 * @return array
 */
function pg_subscription_webhook_data($row, $contact_id, $event, $status_before, $order_id, $now = null)
{
    // The stored date outlives the last charge: a row cancelled with a payment
    // due is never charged on it.
    $next = pg_subscription_operator_next_charge($row, $now);

    return array(
        'id'              => (int) ($row['id'] ?? 0),
        'customer_id'     => ((int) $contact_id > 0) ? (int) $contact_id : null,
        'product_id'      => (int) ($row['product_id'] ?? 0),
        'status'          => (string) ($row['status'] ?? ''),
        'previous_status' => (string) $status_before,
        'kind'            => (string) $event,
        'order_id'        => ((int) $order_id > 0) ? (int) $order_id : null,
        'amount'          => (int) ($row['amount'] ?? 0),
        'currency'        => (string) ($row['currency'] ?? ''),
        'payment_service' => (string) ($row['driver'] ?? ''),
        'next_charge_at'  => ($next > 0) ? gmdate('Y-m-d\TH:i:s\Z', $next) : null,
        'retry_count'     => (int) ($row['retry_count'] ?? 0),
        'product_name'    => (string) ($row['product_name'] ?? ''),
        'order_number'    => (string) ($row['order_number'] ?? ''),
    ) + pg_subscription_price_pending_fields($row);
}

/**
 * A price change told but not charged yet, as the webhook and the API name
 * it: new_amount (minor units of the subscription's currency) from
 * new_amount_date (Y-m-d) on, both null for none and for a cancelled or
 * ended row, which is never charged it; new_amount_reason when the buyer's
 * VAT id is the cause. Pure.
 *
 * @param array $row the subscriptions row, with price_pending
 *                   (pg_subscription_price_pending()) when read
 * @return array new_amount, new_amount_date, new_amount_reason
 */
function pg_subscription_price_pending_fields($row)
{
    $pending = in_array((string) ($row['status'] ?? ''), array('active', 'past_due', 'paused'), true) ? ($row['price_pending'] ?? null) : null;

    return array(
        'new_amount'      => is_array($pending) ? (int) $pending['amount'] : null,
        'new_amount_date' => is_array($pending) ? (string) $pending['date'] : null,
        'new_amount_reason' => pg_subscription_notice_reason_code($pending['reason'] ?? ''),
    );
}

/**
 * Announces a written subscription event to the webhook subscribers
 * (pg_announce()). A failure here never stops the move or the renewal that
 * called it.
 *
 * @param int    $id
 * @param string $event
 * @param string $status_before
 * @param string $status_after
 * @param int    $order_id
 * @param array  $beside       fields of this event alone (a skip's skipped_date)
 * @return bool true when an event was handed over
 */
function pg_subscription_announce($id, $event, $status_before, $status_after, $order_id = 0, $beside = array())
{
    $name = pg_subscription_webhook_event($event, $status_before, $status_after);

    if ($name === '') {
        return false;
    }

    try {
        $row = pg_subscription_row_for_event($id, $order_id);

        if ($row === null) {
            return false;
        }

        pg_announce($name, pg_subscription_webhook_data($row, (int) $row['contact_id'], $event, $status_before, $order_id) + (array) $beside);
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The webhook of subscription {var:1} could not be prepared: {var:2}',
            'vars'   => array((int) $id, $exception->getMessage()),
        )), 'UNKNOWN');

        return false;
    }

    return true;
}

/**
 * The subscription as it stands now, as an event about it is written from
 * (pg_subscription_webhook_data()), with its contact_id.
 *
 * @param int $id
 * @param int $order_id the order the event is about, 0 for none
 * @return array|null null when the subscription is gone
 */
function pg_subscription_row_for_event($id, $order_id)
{
    $row = db_item("SELECT s.id, s.product_id, s.driver, s.status, s.amount, s.currency, s.next_charge_at, s.retry_count,
            s.created_at, s.period, " . pg_subscription_skip_facts_sql() . ",
            COALESCE(u.user_contact, 0) AS contact_id, COALESCE(p.name, '') AS product_name
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        LEFT JOIN user AS u ON u.user_id = s.user_id
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE s.id = '" . e((int) $id) . "'");

    if (!$row) {
        return null;
    }

    $row['order_number'] = ((int) $order_id > 0) ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . e((int) $order_id) . "'") : '';
    $row['price_pending'] = pg_subscription_price_pending($row);

    return $row;
}

/**
 * Tells the flows of a price change and of a change. They are for flows alone,
 * so nothing goes to the webhooks, and each is kept only while a live flow
 * waits for it (pg_event_record()). The subscription event's id is the key: a
 * flow starts once for it. A failure here never stops the mail.
 *
 * @param int        $id
 * @param int        $event_id
 * @param string     $event         subscription_events.kind, or charge_moved
 * @param string     $action        pg_subscription_mail_action()
 * @param string     $status_before
 * @param int        $order_id
 * @param array|null $notice        amount and detail of a price_notice event
 * @param string     $moved         Y-m-d, the day told before of a charge_moved
 * @return void
 */
function pg_subscription_flow_announce($id, $event_id, $event, $action, $status_before, $order_id, $notice, $moved)
{
    $names = array('subscription_price_changed' => 'subscription.price_changed', 'subscription_updated' => 'subscription.updated');

    if (!isset($names[$action])) {
        return;
    }

    try {
        // The mail about a moved charge is asked for without the id of the
        // event that moved it.
        if ((string) $event === 'charge_moved') {
            $event_id = (int) db_value("SELECT MAX(id) FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'skip_taken_back')");
        }

        $row = ((int) $event_id > 0) ? pg_subscription_row_for_event($id, $order_id) : null;

        if ($row === null) {
            return;
        }

        $data = pg_subscription_webhook_data($row, (int) $row['contact_id'], $event, $status_before, $order_id);

        // The amount this notice tells; another one may come before it.
        if ($action === 'subscription_price_changed') {
            $parts = pg_subscription_notice_parts($notice['detail'] ?? '');
            $data = array(
                'new_amount'        => (int) ($notice['amount'] ?? 0),
                'new_amount_date'   => $parts['date'],
                'new_amount_reason' => pg_subscription_notice_reason_code($parts['reason']),
            ) + $data;
        }

        if ((string) $moved !== '') {
            $data['moved_from_date'] = (string) $moved;
        }

        pg_event_record($names[$action], $data + array('_key' => (string) (int) $event_id));
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The flows could not be told of subscription {var:1}: {var:2}',
            'vars'   => array((int) $id, $exception->getMessage()),
        )), 'UNKNOWN');
    }
}

/* ---------------------------------------------------------------------------
   Price changes
   --------------------------------------------------------------------------- */

/**
 * How many days ahead a price change is told before it is charged.
 *
 * @return int
 */
function pg_subscription_price_notice_days()
{
    return 14;
}

/**
 * Whether a subscription's price can be held against products.price, which
 * is in the store's base currency: only while the subscription is kept in
 * that currency. One of a market's order, or one made before the store's
 * base currency was changed, keeps the amount it was made with: its figure
 * next to the product's is two currencies read as one. Pure but for the
 * default base.
 *
 * @param array       $row  the subscriptions row (currency)
 * @param string|null $base BASE_CURRENCY_CODE when omitted
 * @return bool true also when either currency is not known
 */
function pg_subscription_price_comparable($row, $base = null)
{
    if ($base === null) {
        $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    }

    $base = pg_order_currency_code($base);
    $currency = pg_order_currency_code($row['currency'] ?? '');

    return ($base === '') || ($currency === '') || ($currency === $base);
}

/**
 * The day whose tax rates count for a subscription: the charge's own, for a
 * notice the next charge's, as a rate may be known before it begins. Pure.
 *
 * @param array       $row        the subscriptions row (next_charge_at)
 * @param string|null $charge_day Y-m-d of the charge, null for the next one
 * @param string|null $today      Y-m-d, today when omitted
 * @return string Y-m-d, never a day that has passed
 */
function pg_subscription_rate_day($row, $charge_day = null, $today = null)
{
    $next = (int) ($row['next_charge_at'] ?? 0);

    return max(($today === null) ? date('Y-m-d') : (string) $today, (string) ($charge_day ?? (($next > 0) ? date('Y-m-d', $next) : '')));
}

/**
 * What the store charges today for a subscription's product: its price for
 * this customer (pg_subscription_customer_price()), and the tax rate the cart takes for the address it goes to (the one chosen for
 * it, else the first order's recipient, else the billing one). For a
 * subscription kept in another currency than the store's base its own net
 * price stands for the product's (pg_subscription_own_today()). Null when
 * the first order, its recipient or the product is gone.
 *
 * @param array       $row        the subscriptions row (id, amount, currency,
 *                                next_charge_at)
 * @param string|null $charge_day Y-m-d of the charge the tax is asked for; null
 *                                for the charge a price notice given now is
 *                                about (pg_subscription_rate_day())
 * @return array|null price (minor units), rate (percent), step (the smallest
 *                    unit of the order's money), include_tax (whether the
 *                    first order's prices hold their tax) and own_rate (the
 *                    shop's own rate for the product, taken out of such a
 *                    price while rate is 0); for a first order under the
 *                    reverse charge also vat (pg_subscription_vat_state()),
 *                    free_rate and taxed_rate (the rate while its VAT id holds
 *                    and once it has ended); for one sold tax-exempt the same
 *                    two with exemption (pg_subscription_exemption_state())
 */
function pg_subscription_price_today($row, $charge_day = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $tried = pg_subscription_line_tried()[(int) ($row['id'] ?? 0)] ?? null;
    $sale = db_item("SELECT o.id AS order_id, o.billing_country, o.billing_state, o.tax_exempt" . (pg_schema_has('orders', 'prices_include_tax') ? ', o.prices_include_tax' : '') . (pg_vat_order_ready() ? ', o.vat_id, o.vat_checked_at, o.vat_request_id' : '') . ",
            " . pg_subscription_line_columns_sql() . "oi.ship_to_id, oi.product_id, oi.recurring_start_date, oi.price AS line_price, oi.quantity, oi.tax_total, " . (pg_schema_has('order_items', 'tax_rate') ? 'oi.tax_rate AS line_rate, ' : '') . "st.id AS recipient_id, st.country, st.state,
            p.price, p.selection_type, p.taxable, p.tax_rate" . (pg_schema_has('products', 'tax_class') ? ', p.tax_class' : '') . "
        FROM subscriptions AS s
        INNER JOIN orders AS o ON o.id = s.order_id
        INNER JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        INNER JOIN products AS p ON p.id = " . (is_array($tried) ? "'" . (int) $tried['product_id'] . "'" : 's.product_id') . "
        LEFT JOIN ship_tos AS st ON st.id = oi.ship_to_id
        WHERE s.id = '" . e((int) ($row['id'] ?? 0)) . "'");

    $sale = pg_subscription_address_sale($sale, (int) ($row['id'] ?? 0));

    if (!$sale || (((int) $sale['ship_to_id'] > 0) && ((int) $sale['recipient_id'] <= 0))) {
        return null;
    }

    $sale = pg_tax_exempt_line_order($sale, $sale['tax_total']);
    $own = isset($sale['own_quantity']) ? (int) $sale['own_quantity'] : null;

    if (is_array($tried)) {
        $sale['product_id'] = (int) $tried['product_id'];
    } elseif ($own !== null) {
        $sale['product_id'] = $sale['own_product_id'];
    }

    $rate_day = pg_subscription_rate_day($row, $charge_day);
    $today = array(
        'price' => (string) $sale['price'],
        'rate'  => pg_subscription_tax_rate_today($sale, $rate_day),
        'step'  => max(pg_order_money_step((int) $sale['order_id']), pg_currency_minor_step(((string) ($row['currency'] ?? '') !== '') ? $row['currency'] : (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''))),
    );

    if (!empty($sale['prices_include_tax'])) {
        $today['include_tax'] = 1;
        $today['own_rate'] = pg_subscription_own_rate($sale);
    }

    $vat = pg_subscription_vat_state($sale, pg_subscription_vat_last((int) $row['id']));

    if ($vat !== null) {
        $today['vat'] = $vat;
        $today['free_rate'] = $today['rate'];
        $today['taxed_rate'] = pg_subscription_tax_rate_today(pg_subscription_tax_order($sale, $vat, ''), $rate_day);
        $today['rate'] = $today[($vat['status'] === 'ended') ? 'taxed_rate' : 'free_rate'];
    } elseif (pg_vat_order_tax_mode($sale['tax_exempt'], (string) ($sale['vat_id'] ?? '')) === 'exempt') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_exemption.php');

        $today['exemption'] = pg_subscription_exemption_today($sale, $row, $charge_day);
        $today['free_rate'] = $today['rate'];
        $today['taxed_rate'] = pg_subscription_tax_rate_today(array('tax_exempt' => '0') + $sale, $rate_day);
        $today['rate'] = $today[($today['exemption']['status'] === 'ended') ? 'taxed_rate' : 'free_rate'];
    }

    if (!pg_subscription_price_comparable($row)) {
        // The net price is the one charged now, so it is read with the
        // quantity charged now, also while another one is tried.
        return pg_subscription_own_today($row, $today, pg_subscription_line_of(array(
            'price'     => $sale['line_price'],
            'quantity'  => $sale['quantity'],
            'tax_total' => $sale['tax_total'],
            'tax_rate'  => $sale['line_rate'] ?? null,
            'include_tax' => $today['include_tax'] ?? 0,
        ), $own, null, pg_currency_minor_step((string) ($row['currency'] ?? ''))), pg_subscription_renewal_last_line(array('id' => $row['id'], 'product_id' => $sale['product_id'], 'quantity' => $own)), pg_subscription_price_notices((int) $row['id']));
    }

    // What the cart takes from this customer, not the shop's own price.
    $today['price'] = (string) pg_subscription_customer_price($sale['order_id'], pg_subscription_contact_id($row['id']), $sale['product_id'], $sale['price']);

    return $today;
}

/**
 * The tax rate the cart takes on a day for a subscription's product and its
 * first order, from the functions of update_order_item_taxes(): the address's
 * zone or member state, the product's own rate and class, the Tax switch, the
 * order's exemption and the reverse charge.
 *
 * @param array  $sale the row pg_subscription_price_today() reads
 * @param string $date Y-m-d
 * @return float percent, 0 when no tax is taken
 */
function pg_subscription_tax_rate_today($sale, $date)
{
    $shipped = (int) $sale['ship_to_id'] > 0;
    $country = (string) ($shipped ? $sale['country'] : $sale['billing_country']);
    $state = (string) ($shipped ? $sale['state'] : $sale['billing_state']);
    $list_country = '';
    $zone_rate = pg_tax_rate_for_buyer_address($country, $state, $date, $list_country);
    $lines = pg_vat_reverse_charge_lines(array(array(
        'rate'       => pg_tax_class_line_rate(pg_tax_switched_on(), $sale['taxable'], $sale['tax_rate'], $zone_rate, $list_country, (string) ($sale['tax_class'] ?? 'standard'), $date),
        'country'    => $country,
        'ship_to_id' => (int) $sale['ship_to_id'],
    )), pg_vat_order_tax_mode($sale['tax_exempt'], (string) ($sale['vat_id'] ?? '')), (string) pg_erp_store_country());

    return (float) $lines[0]['rate'];
}

/**
 * The shop's own rate for a product, as it comes out of a price that holds
 * its tax for a buyer who pays none (pg_cart_line_untaxed_rate()).
 *
 * @param array $product taxable, tax_rate, tax_class, selection_type
 * @return float percent, 0 where the price stands as typed for everybody
 */
function pg_subscription_own_rate($product)
{
    return pg_tax_switched_on()
        ? pg_cart_line_untaxed_rate(array('today_known' => true, 'today_rate' => 0) + $product, pg_shop_own_tax_state())
        : 0.0;
}

/**
 * The unit price a subscription is charged for a typed price: in whole units
 * of its money and, where the first order's prices hold their tax and its
 * buyer pays none today, without the shop's own rate, as the cart takes it.
 * Pure.
 *
 * @param int|string $price minor units
 * @param array|null $today pg_subscription_price_today()
 * @return int
 */
function pg_subscription_unit_price($price, $today)
{
    $step = (int) ($today['step'] ?? 1);
    $price = (int) pg_round_to_step((int) round((float) $price), $step);

    return (empty($today['include_tax']) || ((float) ($today['rate'] ?? 0) > 0)) ? $price
        : pg_price_without_tax($price, $today['own_rate'] ?? 0, $step);
}

/**
 * Whether a line was charged at a tax rate: by its stored rate, else (a line
 * older than the column) by its tax, which as a share of its order's may lie
 * one smallest unit off the rate's own figure. Pure.
 *
 * @param array $item the line (price, quantity, tax_total, tax_rate, include_tax)
 * @param float $rate percent
 * @param int   $step the smallest unit of the money, in hundredths
 * @return bool
 */
function pg_subscription_line_taxed_at($item, $rate, $step = 1)
{
    if (isset($item['tax_rate']) && ($item['tax_rate'] !== '')) {
        return pg_decimal_units($item['tax_rate'], 3) === pg_decimal_units($rate, 3);
    }

    $subtotal = (int) round((float) ($item['price'] ?? 0)) * max(1, (int) ($item['quantity'] ?? 1));

    $tax = pg_tax_lines_by_rule($item['include_tax'] ?? 0, array(array('amount' => $subtotal, 'rate' => $rate)))[0];

    return abs($tax - (int) round((float) ($item['tax_total'] ?? 0))) <= max(1, (int) $step);
}

/**
 * What a subscription line costs at the product's price now, or at its own
 * net price in another currency than the store's: the unit price times the
 * line's quantity, plus its tax. While $item['today'] is known and its rate
 * is another than the line's, the tax is the cart's at that rate
 * (pg_order_line_taxes()), as it is for a quantity of the subscription's own
 * (taxed_anew); else the line's own tax moves with the price, so
 * an unchanged price and rate make the amount charged to the minor unit.
 * In a currency without decimals the price is taken in whole units, as the
 * cart charges it. Where the first order's prices hold their tax the amount
 * is the unit price times the quantity, so a changed rate leaves it. Pure.
 *
 * @param array     $item          the first order's line (price, quantity,
 *                                 tax_total, tax_rate, include_tax; today:
 *                                 pg_subscription_price_today())
 * @param int|string $product_price products.price, minor units
 * @return int minor units, 0 when no amount can be made
 */
function pg_subscription_price_amount($item, $product_price)
{
    $price = pg_subscription_unit_price($product_price, $item['today'] ?? null);
    $line_price = (int) round((float) ($item['price'] ?? 0));
    $quantity = max(1, (int) ($item['quantity'] ?? 1));

    if (($price <= 0) || ($line_price <= 0)) {
        return 0;
    }

    $today = $item['today'] ?? null;

    if (!empty($item['include_tax'])) {
        // Without today's rate a line sold without tax does not say whether
        // its buyer still pays none: no amount is made for it.
        return (is_array($today) || ((int) round((float) ($item['tax_total'] ?? 0)) !== 0)) ? $price * $quantity : 0;
    }

    if (is_array($today)) {
        $rate = (float) ($today['rate'] ?? 0);
        $step = (int) ($today['step'] ?? 1);

        if (!empty($item['taxed_anew']) || !pg_subscription_line_taxed_at($item, $rate, $step)) {
            return $price * $quantity + (int) pg_order_line_taxes(array(array('amount' => $price * $quantity, 'rate' => $rate)), $step)[0];
        }
    }

    $tax = (int) round((float) ($item['tax_total'] ?? 0));

    if ($price !== $line_price) {
        // In whole units of the money: half a yen cannot be charged.
        $step = max(1, (int) ($today['step'] ?? 1));
        $tax = (int) round($tax * $price / $line_price / $step) * $step;
    }

    return $price * $quantity + $tax;
}

/**
 * The date a price change noticed now takes effect: the next charge when it
 * is at least pg_subscription_price_notice_days() away, else the first charge
 * of the series after that. Pure.
 *
 * @param array $row  the subscriptions row
 * @param array $item the first order's line (recurring_start_date)
 * @param int   $now
 * @return int unix time, 0 when the row has no next charge
 */
function pg_subscription_price_effective_at($row, $item, $now)
{
    $next = (int) ($row['next_charge_at'] ?? 0);
    $from = pg_calendar_days_later(pg_subscription_price_notice_days(), (int) $now);

    if ($next <= 0) {
        return 0;
    }

    if ($next >= $from) {
        return $next;
    }

    return pg_subscription_price_series_after($row, $item, max($next, $from - 1));
}

/**
 * The first charge of a subscription's series after a moment. Pure.
 *
 * @param array $row   the subscriptions row (created_at, period)
 * @param array $item  the first order's line (recurring_start_date)
 * @param int   $after
 * @return int unix time
 */
function pg_subscription_price_series_after($row, $item, $after)
{
    $created_at = (int) ($row['created_at'] ?? 0);
    $first_at = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', $created_at);

    return pg_subscription_renewal_next_at(($first_at > 0) ? $first_at : $created_at, (string) ($row['period'] ?? ''), (int) $after);
}

/**
 * Whether a payment is left on the date a price change takes effect: a line
 * with a number of payments may take its last one before it. Pure.
 *
 * @param array $row  the subscriptions row, with renewed_count (its 'renewed'
 *                    events)
 * @param array $item the first order's line (recurring_number_of_payments,
 *                    recurring_start_date)
 * @param int   $at   pg_subscription_price_effective_at()
 * @return bool
 */
function pg_subscription_price_reached($row, $item, $at)
{
    $left = pg_subscription_renewal_payments_left($row, $item, (int) ($row['renewed_count'] ?? 0));

    if ($left < 0) {
        return true;
    }

    $created_at = (int) ($row['created_at'] ?? 0);
    $first_at = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', $created_at);
    $charge_at = (int) ($row['next_charge_at'] ?? 0);

    // Each charge before the date takes one of the payments left.
    while (($left > 0) && ($charge_at > 0) && ($charge_at < (int) $at)) {
        $left--;
        $charge_at = pg_subscription_renewal_next_at(($first_at > 0) ? $first_at : $created_at, (string) ($row['period'] ?? ''), $charge_at);
    }

    return $left > 0;
}

/**
 * The price notice a running subscription needs now: the product's price
 * and today's tax rate make an amount other than the one last told (the
 * latest notice, else the amount charged). An increase and a decrease alike,
 * so the mail always says what will be charged; the same new amount is never
 * told twice, but for a tax exemption that ends later than was told. In another currency than the store's the subscription's own
 * net price stands for the product's (pg_subscription_own_today()). None for
 * one whose last payment comes before the date. An amount above a told
 * decrease that is not charged yet starts a charge after it, so the decrease
 * is charged on the date the customer was given.
 * Pure but for the default base.
 *
 * @param array           $row           the subscriptions row, with
 *                                       renewed_count
 * @param array           $item          the first order's line, with today
 * @param int|string      $product_price what the product costs this customer:
 *                                       today's price while it is known, else
 *                                       products.price
 * @param int|string|null $notice_amount the latest price_notice's amount,
 *                                       null when there is none
 * @param int             $now
 * @param string|null     $base          BASE_CURRENCY_CODE when omitted
 * @param array           $notices       pg_subscription_price_notices()
 * @return array|null amount, detail (the date it takes effect, Y-m-d)
 */
function pg_subscription_price_notice_plan($row, $item, $product_price, $notice_amount, $now, $base = null, array $notices = array())
{
    $own = $item['today'] ?? null;

    if (isset($own['currency'])) {
        // While its rate stands the amount is not worked out again.
        if (isset($own['held']) && pg_subscription_line_taxed_at($own['held'], (float) $own['rate'], (int) $own['step'])) {
            return null;
        }

        $product_price = $own['price'];
        $notice_amount = $own['told'];
        $notices = pg_subscription_own_notices($row, $notices, $base);
    } elseif (!pg_subscription_price_comparable($row, $base)) {
        return null;
    }

    if (!in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true)
        || ((int) ($row['next_charge_at'] ?? 0) <= 0)) {
        return null;
    }

    $amount = pg_subscription_price_amount($item, $product_price);
    $told = ($notice_amount !== null) ? (int) $notice_amount : (int) ($row['amount'] ?? 0);

    // The same amount is told again only when its tax begins later than told.
    if (($amount <= 0) || (($amount === $told) && empty($own['exemption']['later']))) {
        return null;
    }

    $at = pg_subscription_price_effective_at($row, $item, $now);

    if ($at <= 0) {
        return null;
    }

    $charged = (int) ($row['amount'] ?? 0);
    $today = date('Y-m-d', (int) $now);
    $held = pg_subscription_price_decrease_until($charged, $notices, $amount, $today);

    if ($held >= date('Y-m-d', $at)) {
        $at = pg_subscription_price_series_after($row, $item, strtotime($held . ' 23:59:59'));
    }

    // A told increase that is not charged yet is replaced also when no payment
    // reaches the new date: the last payment then keeps the amount it had. A
    // told decrease stays and is charged.
    $rise = ($told > $charged) || (pg_subscription_price_decrease_until($charged, $notices, $told, $today) !== '');

    // Nor is one that a change of the goods kept: the amount that could not
    // begin any more was said there.
    $open = pg_subscription_price_open_notices($charged, $notices, $today);
    $rise = $rise && ($open ? empty(end($open)['stands']) : true);

    if (!$rise && !pg_subscription_price_reached($row, $item, $at)) {
        return null;
    }

    return array('amount' => $amount, 'detail' => date('Y-m-d', $at));
}

/**
 * The told price changes the row has not been charged yet, oldest first. A
 * notice whose date has come and whose amount the row holds was charged, and
 * everything told before it is settled. A change of the goods settles it too,
 * and holds its amount for the charge it was said with until that day. Pure.
 *
 * @param int|string $charged the amount the row holds
 * @param array      $notices pg_subscription_price_notices()
 * @param string     $today   Y-m-d
 * @return array list of amount (int), detail (Y-m-d), reason when the notice
 *               names one (pg_subscription_notice_parts()), and stands for
 *               one told or kept by a change of the goods by the shop, or
 *               held by the change itself
 */
function pg_subscription_price_open_notices($charged, array $notices, $today)
{
    $open = array();

    foreach ($notices as $notice) {
        $amount = (int) ($notice['amount'] ?? 0);
        list('date' => $date, 'reason' => $reason) = pg_subscription_notice_parts($notice['detail'] ?? '');

        if (($amount <= 0) || ($date === '')) {
            continue;
        }

        if (($date <= (string) $today) && ($amount === (int) $charged)) {
            if (preg_match('/; holds ([0-9]{4}-[0-9]{2}-[0-9]{2})$/', (string) $notice['detail'], $match) && ($match[1] > (string) $today)) {
                $open[] = array('amount' => $amount, 'detail' => $match[1], 'stands' => true);
            }

            break;
        }

        $open[] = array('amount' => $amount, 'detail' => $date) + (($reason !== '') ? array('reason' => $reason) : array())
            + (((explode('; ', (string) $notice['detail'], 2)[1] ?? '') === 'stands') ? array('stands' => true) : array());
    }

    return array_reverse($open);
}

/**
 * What a subscription costs on a day: the change told last once its date has
 * come. Until then each decrease told before it is charged from its own
 * date, whatever was told after it; an increase told before it is dropped,
 * so the customer pays the lower amount until the later date, but for one
 * the shop's change of the goods told or kept (stands) below the last
 * amount. Pure.
 *
 * @param int|string $charged the amount the row holds
 * @param array      $open    pg_subscription_price_open_notices()
 * @param string     $date    Y-m-d
 * @return int minor units
 */
function pg_subscription_price_on($charged, array $open, $date)
{
    $amount = (int) $charged;
    $last = count($open) - 1;

    foreach ($open as $index => $notice) {
        if (($notice['detail'] <= (string) $date) && (($index === $last) || ($notice['amount'] < $amount)
            || (!empty($notice['stands']) && ($notice['amount'] <= $open[$last]['amount'])))) {
            $amount = $notice['amount'];
        }
    }

    return $amount;
}

/**
 * The last day a told decrease, or an amount a change of the goods told or
 * kept (stands), must have to itself before $amount, a higher one, may start.
 * Pure.
 *
 * @param int|string $charged the amount the row holds
 * @param array      $notices pg_subscription_price_notices()
 * @param int        $amount  the new amount, minor units
 * @param string     $today   Y-m-d
 * @return string Y-m-d, '' when nothing of these waits below the amount
 */
function pg_subscription_price_decrease_until($charged, array $notices, $amount, $today)
{
    $until = '';

    foreach (pg_subscription_price_open_notices($charged, $notices, $today) as $notice) {
        if ((($notice['amount'] < (int) $charged) || !empty($notice['stands'])) && ($notice['amount'] < (int) $amount) && ($notice['detail'] > $until)) {
            $until = $notice['detail'];
        }
    }

    return $until;
}

/**
 * The amount a renewal charges after its price notices
 * (pg_subscription_price_on()), when it is another than the row's. Only by
 * the notices it can be charged by (pg_subscription_own_notices()). Pure but
 * for the default base.
 *
 * @param array       $row     the subscriptions row
 * @param array|null  $notices pg_subscription_price_notices(), or one notice
 *                             (amount, detail)
 * @param int         $now
 * @param string|null $base    BASE_CURRENCY_CODE when omitted
 * @return int the new amount, 0 when the row's amount stays
 */
function pg_subscription_price_due($row, $notices, $now, $base = null)
{
    if (!is_array($notices)) {
        return 0;
    }

    $notices = pg_subscription_own_notices($row, isset($notices['detail']) ? array($notices) : $notices, $base);
    $charged = (int) ($row['amount'] ?? 0);
    $today = date('Y-m-d', (int) $now);
    $amount = pg_subscription_price_on($charged, pg_subscription_price_open_notices($charged, $notices, $today), $today);

    return ($amount === $charged) ? 0 : $amount;
}

/**
 * The next price change told but not charged yet, of the notices given:
 * the first date the amount becomes another than the row's. Pure.
 *
 * @param int|string $charged the amount the row holds
 * @param array      $notices pg_subscription_price_notices()
 * @param string     $today   Y-m-d
 * @return array|null amount, date (Y-m-d), and reason when its notice names
 *                    one (pg_subscription_notice_parts())
 */
function pg_subscription_price_next_change($charged, array $notices, $today)
{
    return pg_subscription_price_changes($charged, $notices, $today)[0] ?? null;
}

/**
 * Every price change told but not charged yet, of the notices given: each
 * date the amount becomes another. Pure.
 *
 * @param int|string $charged the amount the row holds
 * @param array      $notices pg_subscription_price_notices()
 * @param string     $today   Y-m-d
 * @return array list by date, each as pg_subscription_price_next_change()
 */
function pg_subscription_price_changes($charged, array $notices, $today)
{
    $open = pg_subscription_price_open_notices($charged, $notices, $today);
    $dates = array_unique(array_column($open, 'detail'));
    sort($dates);
    $changes = array();
    $amount = (int) $charged;

    foreach ($dates as $date) {
        $before = $amount;
        $amount = pg_subscription_price_on($charged, $open, $date);

        if ($amount !== $before) {
            $change = array('amount' => $amount, 'date' => $date);

            foreach ($open as $notice) {
                if (($notice['amount'] === $amount) && ($notice['detail'] <= $date)) {
                    $change = array('amount' => $amount, 'date' => $date) + array_intersect_key($notice, array('reason' => ''));
                }
            }

            $changes[] = $change;
        }
    }

    return $changes;
}

/**
 * The next price change of a subscription told but not charged yet. For the
 * lists of My Account and the operator screen, and the webhook.
 *
 * @param array $row the subscriptions row (id, amount, currency)
 * @return array|null amount, date (Y-m-d)
 */
function pg_subscription_price_pending($row)
{
    return pg_subscription_rows_price_pending(array($row))[0]['price_pending'];
}

/**
 * Subscription rows with the next price change of each, told but not charged
 * yet, as price_pending (amount, date; null for none), and the notices it was
 * read from as told, the latest first. One query for all.
 *
 * @param array $rows subscriptions rows (id, amount, currency)
 * @return array the rows, keys kept
 */
function pg_subscription_rows_price_pending(array $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        if ((int) ($row['id'] ?? 0) > 0) {
            $ids[] = (int) $row['id'];
        }
    }

    $told = array();

    if (!empty($ids)) {
        foreach ((array) db_items(pg_subscription_price_pending_sql($ids)) as $notice) {
            $told[(int) $notice['id']][] = $notice;
        }
    }

    foreach ($rows as $key => $row) {
        $rows[$key]['told'] = pg_subscription_own_notices($row, $told[(int) ($row['id'] ?? 0)] ?? array());
        $rows[$key]['price_pending'] = pg_subscription_price_pending_of($row, $rows[$key]['told'], date('Y-m-d'));
    }

    return $rows;
}

/**
 * The next change of the notices given (pg_subscription_price_next_change()),
 * null when the last of a fixed number of payments is taken before its date.
 * Pure.
 *
 * @param array  $row     the subscriptions row (amount)
 * @param array  $notices pg_subscription_price_pending_sql() rows of the
 *                        subscription, the latest first
 * @param string $today   Y-m-d
 * @return array|null amount, date (Y-m-d)
 */
function pg_subscription_price_pending_of($row, array $notices, $today)
{
    $change = pg_subscription_price_next_change($row['amount'] ?? 0, $notices, $today);

    if (($change === null) || !pg_subscription_price_reached($notices[0], $notices[0], (int) strtotime($change['date']))) {
        return null;
    }

    return $change;
}

/**
 * The price notices of several subscriptions, the latest first, each with
 * what its schedule is counted from: none for a donation, as
 * pg_subscription_price_notices().
 *
 * @param int[] $ids
 * @return string
 */
function pg_subscription_price_pending_sql(array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    return "SELECT s.id, e.amount, e.detail, s.created_at, s.period, s.next_charge_at,
            oi.recurring_start_date, oi.recurring_number_of_payments,
            (SELECT COUNT(*) FROM subscription_events AS r
                WHERE (r.subscription_id = s.id) AND (r.kind = 'renewed')) AS renewed_count
        FROM subscription_events AS e
        INNER JOIN subscriptions AS s ON s.id = e.subscription_id
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE (e.subscription_id IN (" . implode(', ', array_map('intval', $ids)) . ")) AND " . pg_subscription_price_told_sql('e.') . "
            AND ((p.selection_type IS NULL) OR (p.selection_type <> 'donation'))
        ORDER BY e.id DESC";
}

/**
 * The price notices of a subscription, the latest first: none for a
 * donation, whose amount the giver chose, also when one was sent. The last
 * fifty are more than the changes that can wait for their date.
 *
 * @param int $id
 * @return array list of amount, detail
 */
function pg_subscription_price_notices($id)
{
    if ((int) $id <= 0) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    return (array) db_items("SELECT amount, detail FROM subscription_events
        WHERE (subscription_id = '" . e((int) $id) . "') AND " . pg_subscription_price_told_sql() . "
            AND NOT EXISTS (SELECT 1 FROM subscriptions AS s
                INNER JOIN products AS p ON p.id = s.product_id
                WHERE (s.id = subscription_events.subscription_id) AND (p.selection_type = 'donation'))
        ORDER BY id DESC LIMIT 50");
}

/**
 * The query the notice run reads: the running rows with a next charge, the
 * first order's line, the product's price and the latest notice's amount.
 * A donation is left out: its amount is the one the giver chose, not the
 * product's price.
 * Placeholders: the last id seen and how many rows; with $one, the id only.
 *
 * @param bool $one
 * @param bool $stopped a paused row and one without a next charge too
 * @return string
 */
function pg_subscription_price_notice_sql($one = false, $stopped = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    return "SELECT s.id, s.status, s.period, s.amount, s.currency, s.next_charge_at, s.created_at, s.card_ref, s.driver,
            " . pg_subscription_line_columns_sql() . "oi.price, oi.quantity, oi.tax_total, " . (pg_schema_has('order_items', 'tax_rate') ? 'oi.tax_rate, ' : '')
            . (pg_schema_has('orders', 'prices_include_tax') ? '(SELECT o.prices_include_tax FROM orders AS o WHERE o.id = s.order_id) AS include_tax, ' : '') . "oi.recurring_start_date, oi.recurring_number_of_payments, p.price AS product_price,
            (SELECT COUNT(*) FROM subscription_events AS r
                WHERE (r.subscription_id = s.id) AND (r.kind = 'renewed')) AS renewed_count,
            (SELECT e.amount FROM subscription_events AS e
                WHERE (e.subscription_id = s.id) AND " . pg_subscription_price_told_sql('e.') . "
                ORDER BY e.id DESC LIMIT 1) AS notice_amount
        FROM subscriptions AS s
        INNER JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        INNER JOIN products AS p ON p.id = s.product_id
        WHERE " . ($stopped ? "s.status IN ('active', 'past_due', 'paused')" : "s.status IN ('active', 'past_due') AND (s.next_charge_at > 0)") . " AND (p.selection_type <> 'donation') AND "
        . ($one ? '(s.id = ?)' : '(s.id > ?) ORDER BY s.id ASC LIMIT ?');
}

/**
 * Tells one subscription of a price change: a price_notice event and the
 * subscription_price_changed mail, under the renewal's lock and checked again
 * inside it, so two runs write one notice. A due row that waits for a key
 * (pg_subscription_renewal_wait_reason()) is told nothing meanwhile: the
 * date in the mail could pass without a charge.
 *
 * @param array $found pg_subscription_price_notice_sql()'s row
 * @param int   $now
 * @param array $io    pg_subscription_renewal_io()
 * @return string noticed, nothing, skipped (another run holds the row)
 */
function pg_subscription_price_notice_run_row($found, $now, array $io)
{
    $id = (int) ($found['id'] ?? 0);

    if ($id <= 0) {
        return 'nothing';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    // The customer's price and the tax rate of today, which the scan's query
    // cannot say.
    $found['today'] = isset($io['today']) ? call_user_func($io['today'], $found) : null;
    $found = pg_subscription_line_of_row($found, $found['today']);

    if (pg_subscription_price_notice_plan($found, $found, $found['today']['price'] ?? $found['product_price'] ?? 0, $found['notice_amount'] ?? null, $now) === null) {
        return 'nothing';
    }

    if (pg_subscription_renewal_is_due($found, $now) && (pg_subscription_renewal_wait_reason($found, $io) !== '')) {
        return 'nothing';
    }

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    $row = call_user_func($io['notice_read'], $id);

    if (is_array($row)) {
        $row['today'] = isset($io['today']) ? call_user_func($io['today'], $row) : null;
        $row = pg_subscription_line_of_row($row, $row['today']);
    }

    $notices = (is_array($row) && isset($io['price_notice'])) ? (array) call_user_func($io['price_notice'], $id) : array();
    $plan = is_array($row) ? pg_subscription_price_notice_plan($row, $row, $row['today']['price'] ?? $row['product_price'] ?? 0, $row['notice_amount'] ?? null, $now, null, $notices) : null;

    if ($plan === null) {
        call_user_func($io['unlock'], $id);

        return 'nothing';
    }

    $reason = pg_subscription_notice_reason($row['today'] ?? null, $row['amount'], $notices, date('Y-m-d', (int) $now));
    $event_id = call_user_func($io['event'], $id, 'price_notice', 0, $plan['amount'], pg_subscription_notice_detail($plan['detail'], $reason, $row['today'] ?? null));
    call_user_func($io['unlock'], $id);
    call_user_func($io['mail'], $id, (int) $event_id, 'price_notice', (string) $row['status'], (string) $row['status'], 0, $plan['detail']);

    return 'noticed';
}

/**
 * Looks at every running subscription for a price change to tell, in
 * batches. Called from the renewal run, once a day.
 *
 * @param int   $now
 * @param array $io pg_subscription_renewal_io()
 * @return int how many notices were written
 */
function pg_subscription_price_notices_run($now, array $io)
{
    $last_id = 0;
    $noticed = 0;

    do {
        $result = db_q(pg_subscription_price_notice_sql(), array($last_id, 200));
        $rows = 0;

        while ($result && ($found = mysqli_fetch_assoc($result))) {
            $rows++;
            $last_id = (int) $found['id'];

            if (pg_subscription_price_notice_run_row($found, $now, $io) === 'noticed') {
                $noticed++;
            }
        }
    } while ($rows === 200);

    if ($noticed > 0) {
        log_activity(pg_log_lang(pg_subscription_price_notices_log($noticed, pg_subscription_price_mail_on())), 'UNKNOWN');
    }

    return $noticed;
}

/**
 * The mail-merge fields only the price change mail fills in, every one always
 * passed. Reads the database only for the reason of an ended VAT id.
 *
 * @param array      $row    the subscriptions row (id, currency), with vat_id
 * @param array|null $notice the price_notice event (amount, detail)
 * @return array name, data, type
 */
function pg_subscription_price_mail_fields($row, $notice)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat_other.php');

    $amount = is_array($notice) ? (int) ($notice['amount'] ?? 0) : 0;
    $currency = (string) ($row['currency'] ?? '');
    $parts = pg_subscription_notice_parts(is_array($notice) ? ($notice['detail'] ?? '') : '');

    return array(
        array('name' => 'subscription_new_amount', 'data' => ($amount > 0) ? trim(pg_money_figure($amount / 100, $currency) . ' ' . $currency) : '', 'type' => ''),
        array('name' => 'subscription_new_date', 'data' => $parts['date'], 'type' => 'date'),
        array('name' => 'subscription_change_reason', 'data' => pg_subscription_notice_reason_of($row, $parts['reason']), 'type' => ''),
    );
}
