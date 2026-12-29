<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * New sales while the shop moves to another base currency (base_move.php).
 * The new base is written at once, the job converts the prices later: until
 * the part PG_BASE_MOVE_SALE_PART names has ended a price of the old base reads as one of the
 * new. So every way that takes a price from the catalogue asks
 * pg_base_move_sale_held() first and, while it holds, answers
 * pg_base_move_sale_text(). The measure is pg_base_move_waits(); no place
 * has one of its own. A payment that has started and a payment service's
 * message are never held.
 *
 * A form's fee and a booking's deposit have an order written before their
 * payment is asked, and no cart that could be priced again. The session keeps
 * the base their amount was written under beside the open payment; when the
 * shop has moved since, the amount is worked out again from the form or the
 * service as it is today, never multiplied by the rate, and shown before
 * anything is charged.
 *
 * A move whose prices are still not converted after PG_BASE_MOVE_SALE_STUCK
 * seconds is an error on System Status and is told to the shop once; Edit
 * Currency then runs the job's next turn on a press of a button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The part of the move that has to end before the shop sells again: the bounds
// of a form's fee are amounts of the settings, which follow the catalogue
// (pg_base_move_sale_part()).
define('PG_BASE_MOVE_SALE_PART', 'settings');

// Seconds after which a held sale counts as stuck.
define('PG_BASE_MOVE_SALE_STUCK', 900);

// Seconds a refused API call is asked to wait (Retry-After).
define('PG_BASE_MOVE_SALE_RETRY', 60);

/* ---------------------------------------------------------------------------
   The hold
   --------------------------------------------------------------------------- */

/**
 * The part a new sale waits for: PG_BASE_MOVE_SALE_PART, or the catalogue
 * where the job has no part of that name. Pure.
 *
 * @param string $part
 * @param array  $parts  pg_base_move_parts()
 * @return string
 */
function pg_base_move_sale_part_for($part, array $parts)
{
    return in_array($part, $parts, true) ? $part : 'catalogue';
}

/**
 * @return string  the part a new sale waits for
 */
function pg_base_move_sale_part()
{
    return pg_base_move_sale_part_for(PG_BASE_MOVE_SALE_PART, pg_base_move_parts());
}

/**
 * Whether a new sale has to wait: the shop is moving to another base currency
 * and its prices are not converted yet. A refused sale of a stuck move tells
 * the shop, as the general job that would tell it may be what has stopped.
 *
 * @return bool
 */
function pg_base_move_sale_held()
{
    if (!pg_base_move_waits(pg_base_move_sale_part())) {
        return false;
    }

    // A save that was killed before it wrote the base holds nothing.
    if (pg_base_move_orphan_drop()) {
        return false;
    }

    pg_base_move_sale_tell(time());

    return true;
}

/**
 * What a held sale is answered with, plain text.
 *
 * @return string
 */
function pg_base_move_sale_text()
{
    return lang('Prices are being updated. Please try again in a few minutes.');
}

/**
 * Marks the sentence on a form while sales are held.
 *
 * @param liveform $liveform
 * @param string   $field  the field it is shown at, '' for none
 * @return bool  whether the caller has to stop
 */
function pg_base_move_sale_refuse($liveform, $field = '')
{
    if (!pg_base_move_sale_held()) {
        return false;
    }

    $liveform->mark_error($field, pg_base_move_sale_text());

    return true;
}

/**
 * The checkout form of this request, from the scripts it has loaded: the
 * express order's, else the order preview's. Pure.
 *
 * @param array $files  get_included_files()
 * @return string  the name of the liveform
 */
function pg_base_move_sale_checkout(array $files)
{
    foreach ($files as $file) {
        if (basename(str_replace('\\', '/', (string) $file)) === 'express_order.php') {
            return 'express_order';
        }
    }

    return 'order_preview';
}

/* ---------------------------------------------------------------------------
   A stuck move
   --------------------------------------------------------------------------- */

/**
 * Whether sales are held for too long. Pure.
 *
 * @param array|null $move  pg_base_move_decode()
 * @param int        $now
 * @return bool
 */
function pg_base_move_sale_stuck($move, $now)
{
    return pg_base_move_part_open($move, pg_base_move_sale_part()) && (((int) $now - (int) $move['at']) > PG_BASE_MOVE_SALE_STUCK);
}

/**
 * pg_base_move_sale_stuck() now.
 *
 * @return bool
 */
function pg_base_move_sale_stuck_now()
{
    return pg_base_move_sale_stuck(pg_base_move_decode((string) pg_base_move_read()), time());
}

/**
 * The panel address of the screen with the button, relative to the software
 * directory: the base currency's, else the list.
 *
 * @return string
 */
function pg_base_move_sale_url()
{
    $id = defined('BASE_CURRENCY_ID') ? (int) BASE_CURRENCY_ID : 0;

    return ($id > 0) ? 'edit_currency.php?id=' . $id : 'view_currencies.php';
}

/**
 * Tells the shop once a move that its sales are held for too long.
 *
 * @param int $now
 * @return string  the alert's code, '' while nothing is stuck
 */
function pg_base_move_sale_tell($now)
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    if (!pg_base_move_sale_stuck($move, $now)) {
        return '';
    }

    pg_staff_lang(function () use ($move) {
        return pg_ops_alert('base_move_stuck', lang(array(
            'string' => 'The shop takes no order: it is moving from {var:1} to {var:2} and its prices are not converted yet. Open the currency in Shipping › All Currencies and press Convert Prices Now.',
            'vars' => array($move['old'], $move['new']),
        )), (string) (int) $move['at']);
    });

    return 'base_move_stuck';
}

/**
 * The card Edit Currency shows while the move is stuck: why the shop takes no
 * order, and the button that runs the job's next turn. '' otherwise.
 *
 * @param int $currency_id  the currency whose screen is open
 * @return string
 */
function pg_base_move_sale_card($currency_id)
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    if (!pg_base_move_sale_stuck($move, time())) {
        return '';
    }

    return '
                <form action="edit_currency.php" method="post" class="alert theme-danger mb-5" id="base_move_stuck">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . (int) $currency_id . '">
                    <p class="mb-3">' . h(lang(array(
                        'string' => 'The shop takes no order: it is moving from {var:1} to {var:2} and its prices are not converted yet. The scheduled job does this; check that it runs, or convert them here.',
                        'vars' => array($move['old'], $move['new']),
                    ))) . '</p>
                    <button type="submit" name="submit_base_move" value="1" class="pg-button pg-button-quiet">' . h(lang('Convert Prices Now')) . '</button>
                </form>';
}

/**
 * Runs the job's next turn up to the end of the part a sale waits for, for the
 * button. The run's own lock keeps a second one out, the general job's too.
 *
 * @return array  ok (bool), message (plain text)
 */
function pg_base_move_sale_turn()
{
    if (!pg_base_move_sale_stuck_now()) {
        return array('ok' => true, 'message' => lang('The prices are converted already. The shop takes orders.'));
    }

    try {
        pg_base_move_run(PG_BASE_MOVE_SECONDS, pg_base_move_sale_part());
    } catch (RuntimeException $exception) {
        log_activity($exception->getMessage(), 'SYSTEM');

        return array('ok' => false, 'message' => lang(array('string' => 'The prices could not be converted: {var:1}', 'vars' => array($exception->getMessage()))));
    }

    pg_system_status_forget();

    if (pg_base_move_part_open(pg_base_move_decode((string) pg_base_move_read()), pg_base_move_sale_part())) {
        return array('ok' => true, 'message' => lang('A part of the prices is converted. Press the button again to go on.'));
    }

    return array('ok' => true, 'message' => lang('The prices are converted. The shop takes orders again.'));
}

/* ---------------------------------------------------------------------------
   A form's fee and a booking's deposit
   --------------------------------------------------------------------------- */

/**
 * What a visitor reads whose amount was worked out again, plain text.
 *
 * @return string
 */
function pg_base_move_payment_text()
{
    return lang('The shop\'s currency has changed, so the amount was worked out again. Nothing was charged. Please check the amount and try again.');
}

/**
 * The note kept beside an amount written now: the base, and the moment of the
 * move's record. null while the prices are not converted: the amount counts
 * as one of another base then. Pure.
 *
 * @param int        $id    what the amount belongs to
 * @param array|null $move  pg_base_move_decode()
 * @param string     $base  the base's code as the request read it
 * @return array|null  order_id, base, move
 */
function pg_base_move_payment_note($id, $move, $base)
{
    if (pg_base_move_part_open($move, pg_base_move_sale_part())) {
        return null;
    }

    return array('order_id' => (int) $id, 'base' => pg_order_currency_code($base), 'move' => is_array($move) ? (int) $move['at'] : 0);
}

/**
 * The note of an order just written for a fee or a deposit. One found from an
 * earlier request on a shop that moved gets none, so its amount is worked out
 * again.
 *
 * @param int $order_id
 * @return array|null  pg_base_move_payment_note()
 */
function pg_base_move_order_note($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $move = pg_base_move_now();

    if (($move !== null) && ((int) db_value("SELECT last_modified_timestamp FROM orders WHERE id = '" . (int) $order_id . "'") < (int) ($_SERVER['REQUEST_TIME'] ?? 0))) {
        return null;
    }

    return pg_base_move_payment_note($order_id, $move, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
}

/**
 * What to do with an open payment of a fee or a deposit, asked when it is
 * shown and when Pay is pressed. Pure.
 *
 * @param array      $pending  the session's open payment: order_id, priced
 * @param array|null $move     pg_base_move_decode()
 * @param string     $base     the base's code as the request read it
 * @param bool       $waits    sales are held
 * @param bool       $started  its payment was asked of a service before
 * @param bool       $pay      Pay was pressed
 * @return string  '' goes on, 'held', 'again' (work the amount out again),
 *                 'confirm' (it was, and has to be shown once more)
 */
function pg_base_move_payment_step(array $pending, $move, $base, $waits, $started, $pay)
{
    if ($waits) {
        return $pay ? 'held' : '';
    }

    $note = is_array($pending['priced'] ?? null) ? $pending['priced'] : null;

    if (pg_base_move_cart_stale($note, (int) ($pending['order_id'] ?? 0), 0, $move, $base)) {
        // The service may still send its message about the payment that was
        // asked: only a new press of Pay asks another amount.
        return ($started && !$pay) ? '' : 'again';
    }

    return ($pay && !empty($note['confirm'])) ? 'confirm' : '';
}

/**
 * Settles an open payment of a fee or a deposit with the shop's base before
 * it is shown or charged.
 *
 * @param array    $pending  the session's open payment
 * @param array    $order    its orders row
 * @param callable $today    the amount as it would be asked today: amount,
 *                           product_id, error ('' or why there is none)
 * @param bool     $pay      Pay was pressed
 * @return array  pending, order, error (what the visitor reads, '' to go on),
 *                gone (the source of the amount is gone)
 */
function pg_base_move_payment_settle(array $pending, array $order, $today, $pay)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $answer = array('pending' => $pending, 'order' => $order, 'error' => '', 'gone' => false);
    $move = pg_base_move_now();

    if ($move === null) {
        return $answer;
    }

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $step = pg_base_move_payment_step($pending, $move, $base, pg_base_move_sale_held(), (string) ($order['transaction_id'] ?? '') !== '', $pay);

    if ($step === '') {
        return $answer;
    }

    if ($step === 'held') {
        $answer['error'] = pg_base_move_sale_text();

        return $answer;
    }

    if ($step === 'confirm') {
        $answer['pending']['priced']['confirm'] = false;
        $answer['error'] = pg_base_move_payment_text();

        return $answer;
    }

    $due = call_user_func($today);

    if ($due['error'] !== '') {
        return array('error' => $due['error'], 'gone' => true) + $answer;
    }

    pg_base_move_payment_write((int) $order['id'], (int) $due['amount'], (int) $due['product_id'], $base);

    // Shown without a press of Pay, another window may still show the old
    // amount: the next press shows this one first.
    $answer['pending']['priced'] = (array) pg_base_move_payment_note((int) $order['id'], $move, $base) + array('confirm' => !$pay);
    $answer['order'] = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $order['id'] . "'");
    $answer['error'] = pg_base_move_payment_text();

    return $answer;
}

/**
 * Writes today's amount on the one-line order of a fee or a deposit
 * (pg_form_payment_order_insert()) that is still incomplete. The order is in
 * the base, so a currency the move wrote on it goes.
 *
 * @param int    $order_id
 * @param int    $amount      minor units
 * @param int    $product_id
 * @param string $base
 * @return void
 */
function pg_base_move_payment_write($order_id, $amount, $product_id, $base)
{
    $charged = pg_order_charged_ready() ? ", orders.charged_currency = '', orders.charged_rate = 0" : '';
    $name = (string) db_value("SELECT name FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");

    db_q("UPDATE orders INNER JOIN order_items ON order_items.order_id = orders.id
        SET orders.subtotal = ?, orders.total = ?, orders.currency_code = ?" . $charged . ",
            order_items.price = ?, order_items.product_id = ?, order_items.product_name = ?
        WHERE orders.id = ? AND orders.status = 'incomplete'",
        array((string) (int) $amount, (string) (int) $amount, (string) $base, (string) (int) $amount, (string) (int) $product_id, mb_substr($name, 0, 255), (string) (int) $order_id)) or output_error('Query failed.');
}

/**
 * The fee an open submission owes by its form today. A figure the visitor
 * typed stays the figure typed, held to today's bounds. Pure but for lang().
 *
 * @param array|null $settings  pg_form_payment_settings()
 * @param int        $typed     the order's total, minor units
 * @param string     $base      the base's code
 * @return array  amount, product_id, error
 */
function pg_base_move_fee_today($settings, $typed, $base)
{
    $gone = array('amount' => 0, 'product_id' => 0, 'error' => lang('This form no longer asks for this payment. Please start a new submission.'));

    if (!is_array($settings)) {
        return $gone;
    }

    if (($settings['amount_source'] ?? '') !== 'product') {
        $typed = (int) pg_round_to_step((int) $typed, pg_currency_minor_step($base));
        $settings['amount_field'] = 'typed';
    }

    $fee = pg_form_fee($settings, array('typed' => number_format($typed / 100, 2, '.', '')));

    if ($fee === null) {
        return $gone;
    }

    $errors = array(
        'below_min' => lang('The amount is below the minimum.'),
        'above_max' => lang('The amount is above the maximum.'),
    );

    return array(
        'amount' => (int) $fee['amount'],
        'product_id' => (int) $fee['product_id'],
        'error' => $fee['ok'] ? '' : ($errors[$fee['error']] ?? lang('Please enter an amount.')),
    );
}

/**
 * The deposit a held booking owes by its service today. Pure but for lang().
 *
 * @param array|null $service  booking_services: price, deposit,
 *                             deposit_product_id
 * @return array  amount, product_id, error
 */
function pg_base_move_deposit_today($service)
{
    $due = is_array($service) ? pg_booking_deposit_due($service) : null;

    return ($due === null)
        ? array('amount' => 0, 'product_id' => 0, 'error' => lang('This service no longer asks for this deposit. Please book your time again.'))
        : array('amount' => (int) $due['amount'], 'product_id' => (int) $due['product_id'], 'error' => '');
}

/**
 * Settles the open deposit of a held booking before it is shown or charged
 * (pg_base_move_payment_settle()).
 *
 * @param array $pending  the session's open deposit: booking_id, order_id
 * @param array $order    its orders row
 * @param bool  $pay      Pay was pressed
 * @return array  pending, order, error, gone
 */
function pg_base_move_deposit_settle(array $pending, array $order, $pay)
{
    return pg_base_move_payment_settle($pending, $order, function () use ($pending) {
        return pg_base_move_deposit_today(db_item("SELECT booking_services.price, booking_services.deposit, booking_services.deposit_product_id
            FROM bookings INNER JOIN booking_services ON booking_services.id = bookings.service_id
            WHERE bookings.id = '" . (int) ($pending['booking_id'] ?? 0) . "' LIMIT 1"));
    }, $pay);
}

/* ---------------------------------------------------------------------------
   A form with a fee, before it is sent
   --------------------------------------------------------------------------- */

/**
 * Whether a form with a fee was drawn before the shop's prices were
 * converted, so the visitor has seen another amount than the one asked now.
 * Pure.
 *
 * @param array|null $note     the session's note of the last drawing
 *                             (pg_base_move_payment_note() of the page)
 * @param int        $page_id
 * @param int        $drawn    when the posted form was drawn, 0 when unknown
 * @param array|null $move     pg_base_move_decode()
 * @param string     $base     the base's code as the request read it
 * @param int        $now
 * @return bool
 */
function pg_base_move_form_behind($note, $page_id, $drawn, $move, $base, $now)
{
    if (!is_array($move) || (pg_order_currency_code($base) !== $move['new'])) {
        return false;
    }

    if (($drawn > 0) && ($drawn < (int) $move['at'])) {
        return true;
    }

    // A form is good for a day (pg_cf_issued_verdict()).
    return pg_base_move_cart_stale($note, $page_id, ($drawn > 0) ? $drawn : ((int) $now - 86400), $move, $base);
}

/**
 * Notes that a form with a fee is drawn with today's amounts. Nothing for a
 * shop that never moved.
 *
 * @param int $page_id
 * @return void
 */
function pg_base_move_form_drawn($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $move = pg_base_move_now();

    if ($move !== null) {
        $_SESSION['software']['form_payment_drawn'][(int) $page_id] = pg_base_move_payment_note($page_id, $move, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    }
}

/**
 * Why a form with a fee cannot be sent now, asked before anything is stored:
 * sales are held, or the form was drawn before the move and its amount is
 * shown again first. '' when it can.
 *
 * @param int   $page_id
 * @param mixed $issued  the posted pg_form_issued
 * @return string  plain text
 */
function pg_base_move_form_refusal($page_id, $issued)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $move = pg_base_move_now();

    if ($move === null) {
        return '';
    }

    if (pg_base_move_sale_held()) {
        return pg_base_move_sale_text();
    }

    $drawn = is_string($issued) ? (int) $issued : 0;
    $signed = ($drawn > 0) ? pg_cf_issued_token($drawn, pg_cf_issued_key()) : '';
    $drawn = (($signed !== '') && hash_equals($signed, (string) $issued)) ? $drawn : 0;
    $note = $_SESSION['software']['form_payment_drawn'][(int) $page_id] ?? null;

    if (!pg_base_move_form_behind($note, (int) $page_id, $drawn, $move, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', time())) {
        return '';
    }

    // The form comes back with today's amount.
    pg_base_move_form_drawn($page_id);

    return pg_base_move_payment_text();
}
