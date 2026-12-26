<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - the contract every payment driver keeps, and the one door to it.
 *
 * A payment service (iyzico, Stripe, PayTR, PayPal) is a driver: a file under
 * includes/payments/<key>.php, or a file an add-on registers with
 * pg_payment_driver_register() (includes/fn/payments.php). The driver is a
 * set of functions with one prefix, pg_payment_<key>_, the way the
 * e-document and SMS layers work: what is not defined is not supported, and
 * pg_payment_can() says so before anyone tries. Callers never call a driver
 * function by name; they go through pg_payment_call(), which loads the
 * driver, catches what it throws and hands back an answer of one fixed shape.
 *
 *   pg_payment_<key>_capabilities()             required: what the service can
 *                                               do beyond the operations below
 *                                               (pg_payment_capability_names())
 *   pg_payment_<key>_fields()                   the settings the Ecommerce card
 *                                               asks for (pg_payment_fields_normalize());
 *                                               none means the driver keeps its own
 *   pg_payment_<key>_prepare($order, $amount)   before the payment form is shown:
 *                                               what the browser needs (a public key,
 *                                               a client secret, an iframe token)
 *   pg_payment_<key>_authorize($order, $amount, $payment)
 *                                               charge, or hold, what the visitor
 *                                               submitted ($payment: the checkout's
 *                                               values for this attempt - the posted
 *                                               card fields, instalment count, token,
 *                                               order lines, return address)
 *   pg_payment_<key>_earlier($order, $amount, $context)
 *                                               what became of the payment the order
 *                                               was sent away with before, asked before
 *                                               a new one is started ($context: driver,
 *                                               the one about to be asked; state, what
 *                                               the visit keeps of the earlier one).
 *                                               One that pays the order answers as
 *                                               authorize(); one that is over, or was
 *                                               given back, answers none; anything else
 *                                               is a failure and nothing new starts
 *   pg_payment_<key>_look($order, $amount)       what became of the payment the order
 *                                               was sent away with, only read: nothing
 *                                               is ended, given back or written. paid
 *                                               and authorized are for the order's
 *                                               total; waiting is a payment that may
 *                                               still come, or whose money is not the
 *                                               order's total; none is one that no
 *                                               longer can (raw.withdraw: the service
 *                                               may still have it open, earlier() ends
 *                                               it there). A payment nobody has begun,
 *                                               or that was left, ends with
 *                                               pg_payment_look_seconds(); one whose
 *                                               money is on its way never by the clock
 *   pg_payment_<key>_complete($order, $amount, $return, $state)
 *                                               the visitor is back from a 3-D Secure
 *                                               or hosted page ($amount: what the
 *                                               order totals now; $return: the request
 *                                               the service sent back; $state: what
 *                                               authorize() asked to keep)
 *   pg_payment_<key>_capture($order, $amount, $transaction_id)
 *                                               take a held amount
 *   pg_payment_<key>_refund($order, $amount, $lines)
 *                                               give back all or part of a payment
 *                                               ($lines: order_items rows, for a
 *                                               service that refunds per line).
 *                                               $order['refund_key'], when the row
 *                                               carries it, is the refund's own name:
 *                                               40 characters 0-9 and a-f, the same for
 *                                               every repeat of one refund. The driver
 *                                               sends it as the idempotency key where
 *                                               the service takes one, and where
 *                                               refund_result() finds it again
 *   pg_payment_<key>_refund_result($order, $sent)
 *                                               what became of a refund whose answer was
 *                                               lost ($sent: key, amount in hundredths,
 *                                               at). Asks only, never refunds. Answers
 *                                               refunded or pending with
 *                                               refund_reference, failed for one that
 *                                               was made and came back, none when the
 *                                               service lists no such refund
 *                                               (pg_payment_refund_found()). Any failure
 *                                               means that nobody knows
 *   pg_payment_<key>_cancel($order, $transaction_id)
 *                                               void a payment before it settles
 *   pg_payment_<key>_notify($headers, $body)    a message the service sends on its
 *                                               own (webhook, server callback); the
 *                                               driver checks its signature
 *
 * A driver that declares 'recurring' gives its mode with it
 * ('recurring' => 'store' or 'psp', pg_payment_recurring_mode()). In store
 * mode the store keeps the subscription and runs the renewals from its cron;
 * the first payment registers the card and answers its token as card_ref.
 * The store-mode operations take the subscriptions row with card_ref opened
 * (pg_subscription_driver_row(), includes/fn/subscriptions.php):
 *
 *   pg_payment_<key>_charge_renewal($subscription)
 *                                               charge the stored card off-session
 *                                               for one period (amount, currency
 *                                               from the row); a charge the card
 *                                               holder must confirm answers redirect
 *                                               with the confirmation address;
 *                                               raw.keys 'refused' (the service
 *                                               takes no request of the site's keys)
 *                                               or 'mode' (test keys, live
 *                                               subscription) on a failure keeps the
 *                                               row waiting instead of failing it, so
 *                                               only for an answer that is certain.
 *                                               A failure says with 'charge' what
 *                                               became of the charge (below).
 *                                               renewal_reference is the charge's own
 *                                               name: sent along with it, and with the
 *                                               first order's reference_code when the
 *                                               service sends messages; the same for
 *                                               every repeat of one attempt, so it is
 *                                               the idempotency key where the service
 *                                               takes one
 *   pg_payment_<key>_renewal_result($subscription, $sent)
 *                                               what became of a renewal charge whose
 *                                               answer was lost ($sent: reference, ''
 *                                               for one sent without; at; amount).
 *                                               Asks only, never charges. Answers as
 *                                               charge_renewal(), or none when the
 *                                               service has no such charge or it can
 *                                               no longer be taken
 *   pg_payment_<key>_renewal_payment($subscription, $number)
 *                                               the payment with that number at the
 *                                               service, when it paid a renewal of
 *                                               this subscription: paid with the
 *                                               number as notify() names it. Asks
 *                                               only. A failure says in raw.misfit
 *                                               what does not fit (unknown, customer,
 *                                               currency, amount, status, refunded),
 *                                               with raw.found and raw.expected
 *                                               (hundredths, currency) for a money
 *                                               misfit; without raw.misfit the
 *                                               service did not answer
 *   pg_payment_<key>_update_card($subscription) the service's hosted page where the
 *                                               customer replaces the stored card
 *   pg_payment_<key>_subscription_cancel($subscription)
 *                                               forget the stored card at the
 *                                               service; the subscription itself
 *                                               ends store-side
 *   pg_payment_<key>_new_card($subscription)    the service's hosted page where the
 *                                               customer enters a card for a
 *                                               subscription another service charged
 *                                               until now (card_ref is ''; order: the
 *                                               first order; return_url). The card is
 *                                               kept for charges without the customer,
 *                                               nothing is charged. Answers redirect
 *                                               with state.page, the name
 *                                               new_card_result() asks by (at most 100
 *                                               characters)
 *   pg_payment_<key>_new_card_result($subscription, $page)
 *                                               what became of that page, asked of the
 *                                               service: saved with card_ref (and
 *                                               card_last4), none while no card was
 *                                               saved there, or a failure when the
 *                                               service did not say
 *
 * One more operation of the store mode belongs to the checkout: an order that
 * charges nothing today but has a subscription to renew
 * (pg_subscription_checkout_card_step()) saves the card without a payment:
 *
 *   pg_payment_<key>_save_card($order, $payment)
 *                                               keep the card the visitor submitted
 *                                               ($payment: as for authorize()) for
 *                                               the renewals; nothing is charged or
 *                                               held. Answers saved with card_ref,
 *                                               and card_last4 when the service
 *                                               gives it; redirect, with the state
 *                                               complete() needs, when the visitor
 *                                               must confirm on a page; or a
 *                                               failure, which is a failed payment
 *
 * Its form is prepare() with an amount of 0. complete() answers saved for a
 * visitor back from that page, and notify() for the service's own message
 * about it.
 *
 * A driver that does not define one of them does not support it:
 * pg_payment_call() answers a failure, as for any operation.
 *
 * $order is the orders row (SELECT *), $amount whole hundredths of the order's
 * currency as everywhere in the store: the driver converts to the service's
 * units (pg_payment_decimal()). A driver never reads $_POST, $_GET, the
 * session or the database tables of an order itself, and never writes them:
 * the caller passes what it needs and records what it answers, so one place
 * decides what an order looks like after a payment. iyzico's wrappers alone
 * write the mark of a payment into orders.transaction_id themselves: it must
 * be there before iyzico is asked, as no message of iyzico names the payment.
 *
 * Every operation answers an array; pg_payment_answer() fills what is missing
 * and refuses what cannot be trusted, so callers read every key without
 * checking it:
 *
 *   success           bool
 *   error             string  a sentence for the visitor or the operator, '' on success
 *   status            string  pg_payment_statuses(), '' for prepare()
 *   transaction_id    string  the service's id of the payment
 *   amount            int|null hundredths the service says it took or returned
 *   redirect_url      string  where the visitor continues (status redirect)
 *   html              string  a page to output instead (a bank's 3-D Secure form)
 *   client            array   public values for the browser (prepare())
 *   state             array   what complete() needs back; the caller keeps it
 *                             server side, never in the page
 *   installments      int     how many instalments the payment was taken in,
 *                             0 when the service does not say
 *   card_brand        string  the card's scheme as the service names it
 *   card_last4        string  the card's last four digits, '' when not given
 *   card_exp_month    string  the card's expiry month (1-12), '' when not given
 *   card_exp_year     string  the card's expiry year (four digits), ''
 *   card_ref          string  the service's token of the card it stored for
 *                             renewals, '' when none; at most 150 characters,
 *                             so its sealed form fits subscriptions.card_ref
 *   fee               int|null hundredths of fee_currency the service kept
 *                             for the payment (its commission and fixed
 *                             fee), null when it does not say; only on a
 *                             success (pg_payment_fee())
 *   fee_currency      string  the fee's currency (ISO 4217, upper case), ''
 *                             when it is the order's own
 *   fee_rate          float   order currency per one unit of fee_currency,
 *                             as the service converted this payment; 0 when
 *                             the fee is in the order's currency or no rate
 *                             was given
 *   refund_reference  string  the service's id of a refund
 *   order_reference   string  notify(): which order the message is about: its
 *                             id, or the payment id the order keeps as its
 *                             transaction_id (includes/payments/callback.php);
 *                             a message the store does not use is a failure
 *                             with raw.ignored set, acknowledged with a 200
 *   reply             string  notify(): the body the service expects back
 *   unclear           bool    a failure that does not say whether the service
 *                             did it: no answer in time, a body that is not
 *                             the service's, a driver that threw an
 *                             exception (a PHP \Error is a plain failure:
 *                             nothing was sent). The caller must not offer
 *                             the same operation again as if nothing had
 *                             happened (a second refund); false on every
 *                             success and on a plain refusal
 *   charge            string  charge_renewal(), renewal_result(): what became
 *                             of a charge that failed. refused: the service
 *                             was asked for it and refused the card, the
 *                             customer's failure; unsent: the card was never
 *                             asked (the service was not reached, refused the
 *                             site's keys or the request, or the store could
 *                             not make it), with raw.unreached when the
 *                             service could not be reached; unclear: sent, and
 *                             nobody knows. A driver that says none of them
 *                             cannot tell, which is unclear
 *   log               array   sentences for the site's activity log, in order;
 *                             the caller writes them, failure or not
 *   raw               array   the service's answer, for the log only; a
 *                             failure keeps the service's own words under
 *                             message ('' when it gave none), and
 *                             pg_payment_call() puts a thrown exception's
 *                             class under exception and its text under message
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
 * The operations a driver may define, with the number of arguments each is
 * called with.
 *
 * @return array operation => argument count
 */
function pg_payment_operations()
{
    return array(
        'prepare'   => 2,
        'authorize' => 3,
        'earlier'   => 3,
        'look'      => 2,
        'complete'  => 4,
        'capture'   => 3,
        'refund'    => 3,
        'refund_result' => 2,
        'cancel'    => 2,
        'notify'    => 2,

        // Store-run subscriptions (recurring mode 'store').
        'charge_renewal'      => 1,
        'renewal_result'      => 2,
        'renewal_payment'     => 2,
        'update_card'         => 1,
        'subscription_cancel' => 1,
        'save_card'           => 2,
        'new_card'            => 1,
        'new_card_result'     => 2,
    );
}

/**
 * What a service can do that is not an operation of its own. A screen asks
 * pg_payment_can() before it offers the matching choice, so a driver that
 * gains one needs no change anywhere else.
 *
 * @return array
 */
function pg_payment_capability_names()
{
    return array(
        'installments',   // the visitor picks a number of instalments
        'wallets',        // Apple Pay, Google Pay or a similar wallet
        'recurring',      // a recurring payment plan is charged through it;
                          // declared with its mode: 'recurring' => 'store'
        'saved_cards',    // a customer's card is kept as the service's token
        'partial_refund', // refund() takes less than the whole payment
        'threeds',        // 3-D Secure; complete() finishes the payment
        'hosted_fields',  // the card is typed into the service's own fields in
                          // the page (prepare() gives what they need); no card
                          // number reaches the site, authorize() gets a token
        'order_currency', // an order kept in another currency than the base
                          // one (a market's, orders.charged_currency) is
                          // charged and refunded in that currency
    );
}

/**
 * The statuses a payment operation can answer with.
 *
 *   paid       the money is taken
 *   authorized the money is held; capture() takes it
 *   pending    the service decides later and tells notify()
 *   redirect   the visitor continues at redirect_url, or with html
 *   refunded   refund() gave the amount back
 *   cancelled  cancel() voided the payment
 *   saved      nothing was charged; the card is kept for renewals (card_ref)
 *   none       earlier() found nothing left of an order's earlier payment, or
 *              renewal_result() of a renewal's: a new one may start;
 *              new_card_result(): no card was saved; look(): nothing of an
 *              order's payment can come any more; refund_result(): the
 *              service has no such refund
 *   waiting    look(): the payment may still come
 *   failed     refund_result(), notify(): the service made the refund, and
 *              the money came back to the store; notify() names it in
 *              raw.refund (key, reference, message)
 *
 * @return array
 */
function pg_payment_statuses()
{
    return array('paid', 'authorized', 'pending', 'redirect', 'refunded', 'cancelled', 'saved', 'none', 'waiting', 'failed');
}

/**
 * How long look() waits for a payment the service reports as not begun or
 * left: PayTR's page stays open for 30 minutes, iyzico's as long, and the
 * request that carries the result needs a moment more.
 *
 * @return int
 */
function pg_payment_look_seconds()
{
    return 35 * 60;
}

/**
 * The statuses each operation may answer a success with. An operation that
 * moves money must say where it is; a success without one of these is not
 * believed.
 *
 * @param string $operation
 * @return array an empty list means no status is expected
 */
function pg_payment_operation_statuses($operation)
{
    switch ((string) $operation) {
        case 'authorize':
            return array('paid', 'authorized', 'pending', 'redirect');

        case 'earlier':
            return array('paid', 'authorized', 'pending', 'redirect', 'none');

        case 'look':
            return array('paid', 'authorized', 'waiting', 'none');

        case 'complete':
            return array('paid', 'authorized', 'pending', 'redirect', 'saved');

        case 'save_card':
            return array('saved', 'redirect');

        case 'new_card':
            return array('redirect');

        case 'new_card_result':
            return array('saved', 'none');

        case 'capture':
            return array('paid');

        case 'charge_renewal':
            return array('paid', 'pending', 'redirect');

        case 'renewal_result':
            return array('paid', 'pending', 'redirect', 'none');

        case 'renewal_payment':
            return array('paid');

        case 'update_card':
            return array('redirect');

        case 'subscription_cancel':
            return array('cancelled');

        case 'refund':
            return array('refunded', 'pending');

        case 'refund_result':
            return array('refunded', 'pending', 'failed', 'none');

        case 'cancel':
            return array('cancelled');

        case 'notify':
            return array('paid', 'authorized', 'pending', 'refunded', 'cancelled', 'saved', 'failed');
    }

    return array();
}

/**
 * Whether a string can be a driver key: lowercase ASCII letters and digits, a
 * letter first, single underscores between words, 2 to 32 characters, so
 * 'payment_' plus the key fits connect_apps.provider and a double underscore
 * can separate the key from a field name (pg_payment_input_name()).
 *
 * @param mixed $key
 * @return bool
 */
function pg_payment_key_valid($key)
{
    return is_string($key)
        && (strlen($key) >= 2)
        && (strlen($key) <= 32)
        && (preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $key) === 1);
}

/**
 * The name of a driver's function for one operation.
 *
 * @param string $key
 * @param string $operation
 * @return string
 */
function pg_payment_function_name($key, $operation)
{
    return 'pg_payment_' . $key . '_' . $operation;
}

/**
 * A driver's declared capabilities, reduced to the known names, each once,
 * in the order pg_payment_capability_names() lists them. 'recurring' counts
 * only with a mode ('recurring' => 'store'): a bare 'recurring' says nothing
 * about who runs the renewals, so it is not offered.
 *
 * @param mixed $declared what pg_payment_<key>_capabilities() returned
 * @return array
 */
function pg_payment_capabilities_normalize($declared)
{
    if (!is_array($declared)) {
        return array();
    }

    $names = array();

    foreach ($declared as $index => $name) {
        if (is_int($index) && is_string($name) && ($name !== 'recurring')) {
            $names[] = $name;
        }
    }

    if (pg_payment_recurring_mode_declared($declared) !== '') {
        $names[] = 'recurring';
    }

    return array_values(array_intersect(pg_payment_capability_names(), $names));
}

/**
 * Who runs the renewals of a recurring payment plan.
 *
 *   store  the store keeps the subscription, charges the stored card from
 *          its cron (charge_renewal()) and retries on its own ladder
 *   psp    the service keeps the subscription and charges it; the store
 *          mirrors what notify() reports
 *
 * @return array
 */
function pg_payment_recurring_modes()
{
    return array('store', 'psp');
}

/**
 * The recurring mode a capabilities() list declares: 'recurring' => 'store',
 * or 'recurring' => array('mode' => 'store').
 *
 * @param mixed $declared what pg_payment_<key>_capabilities() returned
 * @return string a pg_payment_recurring_modes() value, '' when none
 */
function pg_payment_recurring_mode_declared($declared)
{
    if (!is_array($declared) || !array_key_exists('recurring', $declared)) {
        return '';
    }

    $mode = $declared['recurring'];

    if (is_array($mode)) {
        $mode = isset($mode['mode']) ? $mode['mode'] : '';
    }

    return (is_string($mode) && in_array($mode, pg_payment_recurring_modes(), true)) ? $mode : '';
}

/**
 * A driver's recurring mode.
 *
 * @param string $key
 * @return string 'store', 'psp', or '' when it declares no recurring plan
 */
function pg_payment_recurring_mode($key)
{
    if (!pg_payment_load($key)) {
        return '';
    }

    try {
        return pg_payment_recurring_mode_declared(call_user_func(pg_payment_function_name($key, 'capabilities')));
    } catch (\Throwable $exception) {
        return '';
    }
}

/**
 * Whole hundredths as the decimal text most services take: 12345 -> "123.45".
 * The same text the legacy gateways have always sent.
 *
 * @param int|float|string $hundredths
 * @return string
 */
function pg_payment_decimal($hundredths)
{
    return sprintf('%01.2f', round((float) $hundredths) / 100);
}

/**
 * Whether a refund asks for everything the order has not had back yet:
 * orders.total less orders.refunded_amount, in the same hundredths. A service
 * that counts the order's currency in whole units refunds that rest without
 * an amount, so a fraction the total carries is not rounded. Pure.
 *
 * @param array     $order  orders row (total, refunded_amount)
 * @param int|float $amount hundredths asked back
 * @return bool false when the row has no total
 */
function pg_payment_refund_is_rest($order, $amount)
{
    if (!is_array($order) || !isset($order['total']) || !is_numeric($order['total'])) {
        return false;
    }

    $refunded = (isset($order['refunded_amount']) && is_numeric($order['refunded_amount'])) ? (int) round((float) $order['refunded_amount']) : 0;

    return ((int) round((float) $amount) === (int) round((float) $order['total']) - $refunded);
}

/**
 * The refusal of a part refund with a fraction in a currency a service
 * counts in whole units (the yen): rounded, the service would give back
 * another amount than the order records.
 *
 * @param string $currency ISO code
 * @return array an answer
 */
function pg_payment_refund_whole_units_failure($currency)
{
    return pg_payment_failure(lang(array(
        'string' => '{var:1} has no decimals: refund a whole amount, or everything that is left of the payment.',
        'vars'   => array(strtoupper((string) $currency)),
    )));
}

/**
 * The name a refund carries at the service (the orders row's refund_key), ''
 * when it was given none or one of another shape. Pure.
 *
 * @param mixed $order
 * @return string
 */
function pg_payment_refund_key($order)
{
    $key = is_array($order) ? ($order['refund_key'] ?? '') : '';

    return (is_string($key) && (preg_match('/^[0-9a-f]{40}$/D', $key) === 1)) ? $key : '';
}

/**
 * Finds one refund among those a service lists for the payment: the answer of
 * refund_result(). It is told by the name it was sent with. A refund of the
 * same amount without a name, made since, may have been made by hand in its
 * place; that, and whatever else does not say it for certain, is unclear. Pure.
 *
 * @param array $sent    key, amount (hundredths), at (Unix time); step, the
 *                       hundredths the service rounds an amount to (1)
 * @param array $refunds each: key ('' for none), amount (hundredths or null),
 *                       state ('refunded', 'pending', 'failed', '' when the
 *                       service does not say), reference, at (Unix time or null)
 * @param bool  $whole   the list holds every refund of the payment
 * @return array an answer
 */
function pg_payment_refund_found(array $sent, array $refunds, $whole = true)
{
    $key = (string) ($sent['key'] ?? '');
    $amount = (int) ($sent['amount'] ?? 0);
    $step = max(1, (int) ($sent['step'] ?? 1));
    $is_amount = function ($other) use ($amount, $step) {
        return abs((int) $other - $amount) < $step;
    };
    $ours = array();
    $like = false;

    foreach ($refunds as $refund) {
        if (($key !== '') && ((string) $refund['key'] === $key)) {
            $ours[] = $refund;
        } elseif (((string) $refund['key'] === '') && ($refund['state'] !== 'failed')
            && (($refund['amount'] === null) || $is_amount($refund['amount']))
            // The two clocks may differ by a few minutes.
            && (($refund['at'] === null) || ((int) $refund['at'] >= (int) ($sent['at'] ?? 0) - 300))) {
            $like = true;
        }
    }

    // One refund can be listed in parts, one for each line it was taken from.
    $states = array_values(array_unique(array_column($ours, 'state')));

    if ((count($states) === 1) && ($states[0] !== '') && $is_amount(array_sum(array_column($ours, 'amount')))) {
        return array('success' => true, 'status' => $states[0], 'amount' => $amount, 'refund_reference' => (string) $ours[0]['reference']);
    }

    if (($key !== '') && ($ours === array()) && !$like && $whole) {
        return array('success' => true, 'status' => 'none');
    }

    return pg_payment_refund_unknown('');
}

/**
 * The answer of refund_result() when the service did not say what became of
 * the refund.
 *
 * @param string $message the service's or the transport's words, for the log
 * @return array an answer
 */
function pg_payment_refund_unknown($message)
{
    return pg_payment_unclear(lang('The payment service did not say what became of this refund. Look for it on the service\'s own screen.'), array('message' => (string) $message));
}

/**
 * A decimal amount from a service's answer as whole hundredths: "123.45" ->
 * 12345. Rounded, never cut: 19.99 is 1998.9999... as a float.
 *
 * @param mixed $decimal
 * @return int|null null when the value is not a number
 */
function pg_payment_hundredths($decimal)
{
    if (is_int($decimal) || is_float($decimal)) {
        return (int) round($decimal * 100);
    }

    if (!is_string($decimal) || !is_numeric(trim($decimal))) {
        return null;
    }

    return (int) round((float) trim($decimal) * 100);
}

/**
 * A failed answer.
 *
 * @param string $error a sentence the visitor or the operator can read
 * @param array  $raw   what to keep for the log
 * @return array
 */
function pg_payment_failure($error, $raw = array())
{
    return pg_payment_answer('', array(
        'success' => false,
        'error'   => (string) $error,
        'raw'     => is_array($raw) ? $raw : array(),
    ));
}

/**
 * A failed answer that does not say whether the service did it ('unclear'):
 * no answer in time, an answer that cannot be read.
 *
 * @param string $error a sentence the operator can read
 * @param array  $raw   what to keep for the log
 * @return array
 */
function pg_payment_unclear($error, $raw = array())
{
    return pg_payment_answer('', array(
        'success' => false,
        'unclear' => true,
        'error'   => (string) $error,
        'raw'     => is_array($raw) ? $raw : array(),
    ));
}

/**
 * The Site Log line of a return the service did not answer. Also what such a
 * line is found by later, with % for the reason.
 *
 * @param string $service
 * @param int    $order_id
 * @param string $message
 * @return string
 */
function pg_payment_unanswered_line($service, $order_id, $message)
{
    return pg_log_lang(array('string' => '{var:1} did not answer the payment of order #{var:2} ({var:3}): the money may have been taken. Look for the payment on {var:1}\'s own screen before the customer pays again.', 'vars' => array((string) $service, (int) $order_id, (string) $message)));
}

/**
 * The answer of complete() when the service cannot be asked what became of
 * the payment: it does not answer, or the store holds no keys for it now. The
 * visitor may have paid, so nobody is asked to pay again, the staff are told
 * (pg_payment_unclear_alert()) and the wait goes on: the same return sent
 * later still finishes the order.
 *
 * @param string $service  the service's name for the log
 * @param int    $order_id
 * @param string $message  why it could not be asked, for the log
 * @param array  $state    what complete() was given
 * @param string $code
 * @return array
 */
function pg_payment_return_unanswered($service, $order_id, $message, $state, $code = '')
{
    return array(
        'success' => false,
        'unclear' => true,
        'error'   => lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'),
        'state'   => is_array($state) ? $state : array(),
        'log'     => array(pg_payment_unanswered_line($service, $order_id, $message)),
        'raw'     => array('message' => (string) $message, 'code' => (string) $code),
    );
}

/**
 * Why a service cannot be asked when the store holds no keys for it, for the
 * site log.
 *
 * @return string
 */
function pg_payment_no_keys_message()
{
    return pg_log_lang(array('string' => 'its keys are not stored here'));
}

/**
 * The refusal of a refund or a void whose payment id is not the asked
 * service's: an order from before orders.payment_driver does not say which
 * gateway took its card, so a store that changed its gateway may ask the new
 * one about the old one's payment. Nothing is sent. raw.message is for the
 * site log, in the software language.
 *
 * @param string $service        the asked service's name
 * @param string $transaction_id orders.transaction_id
 * @return array
 */
function pg_payment_not_own_failure($service, $transaction_id)
{
    $vars = array((string) $transaction_id, (string) $service);

    return pg_payment_failure(
        lang(array(
            'string' => 'Payment {var:1} was not taken by {var:2}: another payment provider took the cards then. Nothing was sent. Refund it on that provider\'s own screen, then record it on the order\'s return request with "Record a refund made another way"; the order screen has no place to record it.',
            'vars'   => $vars,
        )),
        array('message' => pg_log_lang(array('string' => 'Payment {var:1} was not taken by {var:2}, so nothing was sent. Refund it on the screen of the provider that took it.', 'vars' => $vars))));
}

/**
 * A failed answer that also has lines for the activity log.
 *
 * @param string $error
 * @param array  $log sentences, in order
 * @return array
 */
function pg_payment_failure_logged($error, $log)
{
    return pg_payment_answer('', array(
        'success' => false,
        'error'   => (string) $error,
        'log'     => is_array($log) ? $log : array(),
    ));
}

/**
 * A driver's answer in the fixed shape (see the header of this file).
 *
 * A success the caller cannot act on is turned into a failure, because the
 * caller would otherwise record a payment nobody can account for: no status
 * where the operation must give one, a status the operation cannot have, a
 * redirect with neither an https address nor a page, a callback that names
 * no order, a saved card without the token that charges it.
 *
 * @param string $operation pg_payment_operations() key, '' for none
 * @param mixed  $answer    what the driver returned
 * @return array
 */
function pg_payment_answer($operation, $answer)
{
    $shape = array(
        'success'          => false,
        'error'            => '',
        'status'           => '',
        'transaction_id'   => '',
        'amount'           => null,
        'installments'     => 0,
        'card_brand'       => '',
        'card_last4'       => '',
        'card_exp_month'   => '',
        'card_exp_year'    => '',
        'card_ref'         => '',
        'fee'              => null,
        'fee_currency'     => '',
        'fee_rate'         => 0.0,
        'redirect_url'     => '',
        'html'             => '',
        'client'           => array(),
        'state'            => array(),
        'refund_reference' => '',
        'order_reference'  => '',
        'reply'            => '',
        'unclear'          => false,
        'charge'           => '',
        'log'              => array(),
        'raw'              => array(),
    );

    if (!is_array($answer)) {
        $shape['error'] = lang('The payment service gave no answer.');

        return pg_payment_answer_charge($operation, array(), $shape);
    }

    foreach (array('error', 'status', 'transaction_id', 'card_brand', 'redirect_url', 'html', 'refund_reference', 'order_reference', 'reply') as $text) {
        if (isset($answer[$text]) && is_scalar($answer[$text])) {
            $shape[$text] = trim((string) $answer[$text]);
        }
    }

    foreach (array('client', 'state', 'raw') as $list) {
        if (isset($answer[$list]) && is_array($answer[$list])) {
            $shape[$list] = $answer[$list];
        }
    }

    if (isset($answer['log']) && is_array($answer['log'])) {
        $shape['log'] = array_values(array_map('strval', array_filter($answer['log'], 'is_scalar')));
    }

    // The card's details are kept on the order only in a shape that can be
    // nothing else: four digits, a month, a four-digit year.
    $card_patterns = array('card_last4' => '/^[0-9]{4}$/', 'card_exp_month' => '/^(0?[1-9]|1[0-2])$/', 'card_exp_year' => '/^[0-9]{4}$/');

    foreach ($card_patterns as $card_key => $card_pattern) {
        if (isset($answer[$card_key]) && is_scalar($answer[$card_key]) && (preg_match($card_pattern, trim((string) $answer[$card_key])) === 1)) {
            $shape[$card_key] = trim((string) $answer[$card_key]);
        }
    }

    // A stored card's token, only when its sealed form fits the column.
    if (isset($answer['card_ref']) && is_scalar($answer['card_ref'])) {
        $card_ref = trim((string) $answer['card_ref']);

        if ((strlen($card_ref) <= 150) && (preg_match('/^[\x21-\x7E]+$/', $card_ref) === 1)) {
            $shape['card_ref'] = $card_ref;
        }
    }

    if (isset($answer['installments']) && is_int($answer['installments']) && ($answer['installments'] > 0)) {
        $shape['installments'] = $answer['installments'];
    }

    if (isset($answer['amount']) && is_int($answer['amount'])) {
        $shape['amount'] = $answer['amount'];
    } elseif (isset($answer['amount']) && is_string($answer['amount']) && (preg_match('/^-?[0-9]+$/', $answer['amount']) === 1)) {
        $shape['amount'] = (int) $answer['amount'];
    }

    if (!in_array($shape['status'], pg_payment_statuses(), true)) {
        $shape['status'] = '';
    }

    $shape['success'] = (isset($answer['success']) && ($answer['success'] === true));

    if (!$shape['success']) {
        $shape['status'] = '';
        $shape['unclear'] = (isset($answer['unclear']) && ($answer['unclear'] === true));

        if ($shape['error'] === '') {
            $shape['error'] = lang('The payment was not accepted.');
        }

        return pg_payment_answer_charge($operation, $answer, $shape);
    }

    $shape['error'] = '';
    $expected = pg_payment_operation_statuses($operation);

    $unreadable = ($expected && !in_array($shape['status'], $expected, true))
        || (($shape['status'] === 'redirect')
            && ($shape['html'] === '')
            && (preg_match('#^https://[^\s/]+#i', $shape['redirect_url']) !== 1))
        // A refund that failed is found by its own name, not by the order's.
        || (($operation === 'notify') && ($shape['order_reference'] === '') && (($shape['status'] !== 'failed') || ($shape['refund_reference'] === '')));

    if ($unreadable) {
        // The service said success in a shape the store cannot act on: it is
        // not a refusal either, so the operation may well have been done.
        $shape['success'] = false;
        $shape['unclear'] = true;
        $shape['status'] = '';
        $shape['error'] = lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.');
    } elseif (($shape['status'] === 'saved') && ($shape['card_ref'] === '')) {
        // Nothing was charged, so the visitor can simply try again.
        $shape['success'] = false;
        $shape['status'] = '';
        $shape['error'] = lang('Your card could not be saved. Please try again or use another card.');
    }

    if ($shape['status'] !== 'redirect') {
        $shape['redirect_url'] = '';
        $shape['html'] = '';
    }

    if ($shape['success']) {
        return array_merge($shape, pg_payment_answer_fee($answer));
    }

    return pg_payment_answer_charge($operation, array(), $shape);
}

/**
 * Whether an operation is about a renewal's charge, so that its failure says
 * what became of it ('charge').
 *
 * @param string $operation
 * @return bool
 */
function pg_payment_operation_charges_renewal($operation)
{
    return in_array((string) $operation, array('charge_renewal', 'renewal_result'), true);
}

/**
 * What a failed renewal answer says of its charge: refused, unsent or
 * unclear. Only what the driver says itself counts, except for an answer
 * about the site's keys (raw.keys), with which no card was asked. A driver
 * that does not say cannot tell: unclear, so that the customer is not told of
 * a refusal nobody made and nothing is charged beside it. Pure.
 *
 * @param string $operation
 * @param array  $answer the driver's answer
 * @param array  $shape  pg_payment_answer()'s failure so far
 * @return array the shape with charge, and unclear to match
 */
function pg_payment_answer_charge($operation, $answer, $shape)
{
    $charge = (isset($answer['charge']) && in_array($answer['charge'], array('refused', 'unsent'), true)) ? $answer['charge'] : '';

    if (!pg_payment_operation_charges_renewal($operation)) {
        $shape['charge'] = $charge;

        return $shape;
    }

    if ($shape['unclear']) {
        $charge = 'unclear';
    } elseif (!empty($shape['raw']['keys'])) {
        $charge = 'unsent';
    }

    $shape['charge'] = ($charge !== '') ? $charge : 'unclear';
    $shape['unclear'] = ($shape['charge'] === 'unclear');

    return $shape;
}

/**
 * A payment that does not pay the renewal it was named for (renewal_payment()).
 *
 * @param string $misfit   unknown, customer, currency, amount, status, refunded
 * @param array  $found    hundredths, currency of the payment; empty for none
 * @param array  $expected the same of the renewal
 * @return array
 */
function pg_payment_renewal_misfit($misfit, $found = array(), $expected = array())
{
    return pg_payment_failure(lang('The payment was not accepted.'), array('misfit' => (string) $misfit, 'found' => $found, 'expected' => $expected));
}

/**
 * A renewal whose card was never asked: the store could not make the request,
 * or the service was not reached.
 *
 * @param string $error a sentence the operator can read
 * @param array  $raw   unreached: true when the service could not be reached
 * @param array  $log
 * @return array
 */
function pg_payment_renewal_unsent($error, $raw = array(), $log = array())
{
    return array('success' => false, 'charge' => 'unsent', 'error' => (string) $error, 'raw' => $raw, 'log' => $log);
}

/**
 * Runs the steps of a renewal's charge, so that an error of this site's own
 * is told from a charge that may have gone out: $steps sets $sent right before
 * the request that charges.
 *
 * @param callable $steps function (&$sent): the driver's answer
 * @return array the answer; unsent or unclear when the steps threw
 */
function pg_payment_renewal_guard($steps)
{
    $sent = false;

    try {
        return $steps($sent);
    } catch (\Throwable $exception) {
        $raw = array('exception' => get_class($exception), 'message' => $exception->getMessage());

        return $sent
            ? array('success' => false, 'unclear' => true, 'error' => lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), 'raw' => $raw)
            : pg_payment_renewal_unsent(lang('An error on this site stopped the charge before it was sent.'), $raw);
    }
}

/**
 * The fee keys of a successful answer, each only in a shape that can be
 * nothing else: whole hundredths of zero or more, a three-letter code, a
 * rate above zero. A fee in another currency with no rate keeps its code,
 * so the caller can still convert it at the day's rate.
 *
 * @param array $answer a driver's answer
 * @return array fee, fee_currency, fee_rate
 */
function pg_payment_answer_fee($answer)
{
    $fee = array('fee' => null, 'fee_currency' => '', 'fee_rate' => 0.0);
    $amount = $answer['fee'] ?? null;

    if (is_string($amount) && (preg_match('/^[0-9]+$/', $amount) === 1)) {
        $amount = (int) $amount;
    }

    if (!is_int($amount) || ($amount < 0)) {
        return $fee;
    }

    $fee['fee'] = $amount;
    $currency = (isset($answer['fee_currency']) && is_string($answer['fee_currency'])) ? strtoupper(trim($answer['fee_currency'])) : '';

    if (preg_match('/^[A-Z]{3}$/', $currency) === 1) {
        $fee['fee_currency'] = $currency;
    }

    $rate = $answer['fee_rate'] ?? 0;

    if ((is_int($rate) || is_float($rate)) && is_finite((float) $rate) && ((float) $rate > 0)) {
        $fee['fee_rate'] = (float) $rate;
    }

    return $fee;
}

/**
 * The fee keys a driver answers with: the fee in the currency the service
 * took the payment in, and, when that is not the order's currency, the rate
 * the payment itself was converted at (the order amount over the amount the
 * service took), so the fee is converted the same way.
 *
 * @param int|null $fee            hundredths of $currency, null when not given
 * @param string   $currency       the payment's currency at the service
 * @param string   $order_currency the order's currency
 * @param int      $order_amount   hundredths of the order's currency the payment was for
 * @param int      $paid_amount    hundredths of $currency the service took for it
 * @return array fee, fee_currency, fee_rate; empty when no fee was given
 */
function pg_payment_fee($fee, $currency, $order_currency, $order_amount, $paid_amount)
{
    if (!is_int($fee) || ($fee < 0)) {
        return array();
    }

    $currency = strtoupper(trim((string) $currency));
    $order_currency = strtoupper(trim((string) $order_currency));

    if (($currency === '') || ($currency === $order_currency)) {
        return array('fee' => $fee, 'fee_currency' => '', 'fee_rate' => 0.0);
    }

    return array(
        'fee'          => $fee,
        'fee_currency' => $currency,
        'fee_rate'     => (((int) $order_amount > 0) && ((int) $paid_amount > 0)) ? (int) $order_amount / (int) $paid_amount : 0.0,
    );
}

/**
 * Whether a driver can do something: an operation it defines, or a
 * capability it declares.
 *
 * @param string $key
 * @param string $what an operation (pg_payment_operations()) or a capability
 *                     (pg_payment_capability_names())
 * @return bool
 */
function pg_payment_can($key, $what)
{
    if (!pg_payment_load($key)) {
        return false;
    }

    if (array_key_exists((string) $what, pg_payment_operations())) {
        return function_exists(pg_payment_function_name($key, $what));
    }

    return in_array((string) $what, pg_payment_capabilities($key), true);
}

/**
 * The currencies a driver charges an order in, when it names them: its
 * optional pg_payment_<key>_currencies() (upper-case ISO codes). null when
 * it names none (any currency the service takes) or is not there.
 *
 * @param string $key
 * @return array|null
 */
function pg_payment_driver_currencies($key)
{
    if (!pg_payment_load($key) || !function_exists(pg_payment_function_name($key, 'currencies'))) {
        return null;
    }

    try {
        $listed = call_user_func(pg_payment_function_name($key, 'currencies'));
    } catch (\Throwable $exception) {
        return array();
    }

    $codes = array();

    foreach ((array) $listed as $code) {
        $code = strtoupper(trim((string) $code));

        if (preg_match('/^[A-Z]{3}$/', $code) === 1) {
            $codes[] = $code;
        }
    }

    return array_values(array_unique($codes));
}

/**
 * What a driver's connection page shows to find its keys and make its
 * webhook, from its optional pg_payment_<key>_guide($settings): several
 * portal links in place of the definition's one 'portal', a note on them,
 * and the webhook's steps, events and a link. Without the function, or with
 * nothing usable in its answer, every part is empty and the page draws the
 * definition's portal as before.
 *
 * @param string $key
 * @param array  $settings pg_payment_settings()
 * @return array note (text), portals (label, url), webhook (steps, events,
 *               link: label, url, or null)
 */
function pg_payment_driver_guide($key, $settings)
{
    $guide = array('note' => '', 'portals' => array(), 'webhook' => array('steps' => '', 'events' => array(), 'link' => null));

    if (!pg_payment_load($key) || !function_exists(pg_payment_function_name($key, 'guide'))) {
        return $guide;
    }

    try {
        $given = call_user_func(pg_payment_function_name($key, 'guide'), $settings);
    } catch (\Throwable $exception) {
        return $guide;
    }

    return pg_payment_driver_guide_normalize($given);
}

/**
 * A driver's guide answer checked: texts trimmed, links only on https, event
 * names only as Stripe-like dotted words. Pure.
 *
 * @param mixed $given
 * @return array as pg_payment_driver_guide()
 */
function pg_payment_driver_guide_normalize($given)
{
    $text = function ($value) {
        return is_string($value) ? trim($value) : '';
    };
    $link = function ($value) use ($text) {
        if (!is_array($value) || !isset($value['label'], $value['url'])) {
            return null;
        }

        $label = $text($value['label']);
        $url = $text($value['url']);

        return (($label !== '') && (preg_match('#^https://[^\s/"\'<>]+[^\s"\'<>]*$#i', $url) === 1)) ? array('label' => $label, 'url' => $url) : null;
    };

    $guide = array('note' => '', 'portals' => array(), 'webhook' => array('steps' => '', 'events' => array(), 'link' => null));

    if (!is_array($given)) {
        return $guide;
    }

    if (isset($given['portals']) && is_array($given['portals'])) {
        foreach ($given['portals'] as $portal) {
            $checked = $link($portal);

            if ($checked !== null) {
                $guide['portals'][] = $checked;
            }
        }
    }

    // A note describes the portal links, so it goes with them.
    $guide['note'] = $guide['portals'] ? $text(isset($given['note']) ? $given['note'] : '') : '';

    if (isset($given['webhook']) && is_array($given['webhook'])) {
        $webhook = $given['webhook'];
        $guide['webhook']['steps'] = $text(isset($webhook['steps']) ? $webhook['steps'] : '');
        $guide['webhook']['link'] = $link(isset($webhook['link']) ? $webhook['link'] : null);

        foreach ((isset($webhook['events']) && is_array($webhook['events'])) ? $webhook['events'] : array() as $event) {
            if (is_string($event) && (preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $event) === 1)) {
                $guide['webhook']['events'][] = $event;
            }
        }
    }

    return $guide;
}

/**
 * A driver's capabilities.
 *
 * @param string $key
 * @return array
 */
function pg_payment_capabilities($key)
{
    if (!pg_payment_load($key)) {
        return array();
    }

    try {
        return pg_payment_capabilities_normalize(call_user_func(pg_payment_function_name($key, 'capabilities')));
    } catch (\Throwable $exception) {
        return array();
    }
}

/**
 * Runs one operation of a driver. Never throws: a driver that is missing,
 * does not define the operation, or throws, answers a failure, with the
 * exception's class and message under raw for the log. A thrown exception is
 * unclear (the request may have gone out); a thrown PHP \Error is not.
 *
 * @param string $key
 * @param string $operation pg_payment_operations() key
 * @param array  $args      the operation's arguments, in order
 * @return array pg_payment_answer()
 */
function pg_payment_call($key, $operation, $args = array())
{
    $operations = pg_payment_operations();
    $operation = (string) $operation;

    // Nothing is asked below without the driver's function: a renewal is then
    // not sent, and what became of an earlier one stays unknown.
    $unasked = function ($error) use ($operation) {
        return pg_payment_answer($operation, array('success' => false, 'error' => $error, 'charge' => ($operation === 'charge_renewal') ? 'unsent' : ''));
    };

    if (!isset($operations[$operation]) || !pg_payment_load($key)) {
        return $unasked(lang('This payment method is not available.'));
    }

    $function = pg_payment_function_name($key, $operation);

    if (!function_exists($function)) {
        return $unasked(lang('This payment method cannot do that.'));
    }

    $args = is_array($args) ? array_values($args) : array();
    $args = array_pad(array_slice($args, 0, $operations[$operation]), $operations[$operation], null);

    // The visitor is back from a payment asked in the base currency the shop
    // has moved away from since: the driver reads the order in that currency,
    // and a payment it takes leaves the order in it.
    $priced = ($operation === 'complete') ? pg_payment_return_currency($args[0], $args[3]) : array();
    $returned = is_array($args[0]) ? $args[0] : array();

    if ($priced !== array()) {
        $args[0] = $priced + $returned;
    }

    // Money is taken only for the payment the order holds now, whoever calls
    // (a checkout, a form's fee, a deposit).
    if (($operation === 'complete') && isset($returned['transaction_id'])) {
        $reference = pg_payment_return_reference($key, $args[3], $args[2]);

        if (($reference !== '') && !pg_payment_is_current($returned, $reference)) {
            return pg_payment_answer($operation, pg_payment_not_current_answer($key, $returned, (int) ($returned['id'] ?? 0), $reference));
        }
    }

    // Before the driver is asked: a request that ends in the middle has started
    // the payment all the same.
    if ($operation === 'authorize') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
        pg_order_payment_started_here(is_array($args[0]) ? ($args[0]['id'] ?? 0) : 0);
    }

    try {
        $answer = call_user_func_array($function, $args);
    } catch (\Throwable $exception) {
        $raw = array('exception' => get_class($exception), 'message' => $exception->getMessage());

        // A PHP \Error (an undefined function such as curl_init() on a build
        // without the extension, a programming error in the driver) stops
        // the driver before anything is sent: a plain failure, the operation
        // can be tried again. A renewal's driver says itself what it had
        // sent; an error it did not catch may have come after the charge.
        if (($exception instanceof \Error) && !pg_payment_operation_charges_renewal($operation)) {
            return pg_payment_failure(lang('The payment service could not be reached.'), $raw);
        }

        // An exception from an SDK's network layer has not said what the
        // service did with the request: a dropped connection after the
        // request went out looks the same as one that never left.
        $answer = pg_payment_unclear(
            lang('The payment service could not be reached.'),
            $raw);
        $answer = pg_payment_answer_charge($operation, $answer, $answer);

        // The visitor of a return may have paid: the sentence says so, and
        // the wait goes on.
        if (in_array($operation, array('complete', 'earlier'), true)) {
            $answer['error'] = lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.');
        }

        if ($operation === 'complete') {
            $answer['state'] = is_array($args[3]) ? $args[3] : array();
        }

        pg_payment_keep_record($key, $operation, $answer);

        return $answer;
    }

    $answer = pg_payment_answer($operation, $answer);

    // A return whose payment nobody knows the result of keeps its wait, so
    // that the same return sent again can still finish the order.
    if (($operation === 'complete') && $answer['unclear'] && ($answer['state'] === array()) && is_array($args[3])) {
        $answer['state'] = $args[3];
    }

    // The order cost nothing when the visitor left to confirm the card and
    // costs something now: a saved card does not pay for it.
    if (($operation === 'complete') && ($answer['status'] === 'saved') && ((int) round((float) $args[1]) > 0)) {
        $answer = array('log' => $answer['log']) + pg_payment_failure(lang('Your order has an amount to pay now, and only your card was saved. Nothing was charged. Please review your order and try again.'), $answer['raw']);
    }

    pg_payment_keep_record($key, $operation, $answer);

    if (($priced !== array()) && $answer['success'] && in_array($answer['status'], array('paid', 'authorized', 'pending'), true)) {
        pg_base_move_order_keep($returned, $priced);
    }

    if (in_array($operation, array('authorize', 'earlier', 'complete', 'save_card'), true)) {
        $answer['state'] = pg_payment_state_currency($answer['state'], $args[0], defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    }

    return $answer;
}

/**
 * What a driver keeps for the visitor's return, with the currency the payment
 * was asked in beside it: the base currency may be another one by then. An
 * empty state stays empty (no return is waited for), and a state that names
 * its currency keeps it. Pure but for pg_order_in_move().
 *
 * @param array      $state
 * @param array|null $order  the orders row the driver was given
 * @param string     $base   BASE_CURRENCY_CODE
 * @return array
 */
function pg_payment_state_currency($state, $order, $base)
{
    $currency = pg_order_amount_currency(is_array($order) ? $order : array(), $base);

    if (($state === array()) || isset($state['currency']) || ($currency === '')) {
        return $state;
    }

    return $state + array('currency' => $currency);
}

/**
 * The currency columns of an order whose payment was asked before the shop
 * moved to another base currency (base_move_in_flight.php), array() for every
 * other return. No query unless the payment's currency is not the order's.
 *
 * @param array|null $order
 * @param array|null $state  the driver's state, with pg_payment_state_currency()
 * @return array  charged_currency, charged_rate
 */
function pg_payment_return_currency($order, $state)
{
    if (!is_array($state) || !isset($state['currency'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    return pg_base_move_return_values($order, $state);
}

/**
 * Whether the caller has something to write down that the service will not
 * tell again: it did what was asked, or may have.
 *
 * @param array $answer pg_payment_answer()
 * @return bool
 */
function pg_payment_must_record($answer)
{
    return !empty($answer['success']) || !empty($answer['unclear']);
}

/**
 * Makes sure the database can take the outcome of an operation. A service
 * takes seconds to answer, and a database restarted meanwhile left a card
 * that was charged with no order, or a renewal the next run charged again.
 * A visitor is kept waiting for 20 seconds at most, a scheduled job for two
 * minutes; if the database stays away the error log keeps the payment's
 * number, the only trace there can be.
 *
 * @param string $key
 * @param string $operation
 * @param array  $answer    pg_payment_answer()
 * @return void
 */
function pg_payment_keep_record($key, $operation, $answer)
{
    if (!pg_payment_must_record($answer) || !function_exists('pg_db_guard_wait_back')) {
        return;
    }

    if (!pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20)) {
        @error_log('Pinegrap: the database was lost during a payment and its outcome could not be recorded: '
            . $key . ' ' . $operation . ', ' . (!empty($answer['success']) ? (string) ($answer['status'] ?? '') : 'unclear')
            . ', transaction ' . (string) ($answer['transaction_id'] ?? ''));
    }
}

/**
 * An amount shared over the order lines charged today, for a payment service
 * that is shown a basket: over the lines above zero by what they come to,
 * largest remainder first, so the shares add up to it. A subscription that
 * starts later and a line whose share comes to nothing are left out. Pure
 * but for today's date.
 *
 * @param array  $lines  order lines as submit_order.php reads them
 * @param int    $amount minor units
 * @param string $today  Y-m-d, today's date when ''
 * @return array list of [line, quantity, share in minor units]
 */
function pg_payment_basket_shares($lines, $amount, $today = '')
{
    $kept = array();
    $totals = array();
    $today = ($today !== '') ? (string) $today : date('Y-m-d');

    foreach ((is_array($lines) ? $lines : array()) as $line) {
        $price = (isset($line['price']) && is_numeric($line['price'])) ? (int) $line['price'] : 0;
        $quantity = isset($line['quantity']) ? (int) $line['quantity'] : 1;

        // The same rule as submit_order.php's charged-today lines.
        if (!empty($line['recurring']) && isset($line['recurring_start_date']) && ((string) $line['recurring_start_date'] > $today)) {
            continue;
        }

        if (($price > 0) && ($quantity > 0)) {
            $kept[] = array($line, $quantity);
            $totals[] = $price * $quantity;
        }
    }

    if (((int) $amount <= 0) || empty($totals)) {
        return array();
    }

    $shares = array();

    foreach (pg_tax_spread((int) $amount, $totals) as $index => $share) {
        if ($share > 0) {
            $shares[] = array($kept[$index][0], $kept[$index][1], $share);
        }
    }

    return $shares;
}
