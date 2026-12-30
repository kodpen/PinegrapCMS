<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks iyzico about the orders of the storefront API that were sent to its own
 * page and whose shopper has not come back. iyzico sends the site no message
 * for such a payment, so without a question the order would wait for ever. A
 * payment it took completes the order the way the shopper's return does
 * (pg_storefront_payment_back()), under the same lock.
 *
 * Loaded by the general job when such an order waits, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');

/**
 * How many seconds after the start of a payment iyzico is asked. The first two
 * fall while its page is still open, the third just after it closed (35
 * minutes, pg_payment_iyzico_open_seconds()). The last one ends the questions.
 */
const PG_STOREFRONT_PAYMENT_STEPS = array(300, 900, 2160, 3600, 7200, 14400, 28800, 86400);

/**
 * The questions of one run, and the seconds after which no further one starts.
 */
const PG_STOREFRONT_PAYMENT_A_RUN = 5;
const PG_STOREFRONT_PAYMENT_SECONDS = 20;

/**
 * The config_text row that keeps how far each waiting payment was asked.
 */
const PG_STOREFRONT_PAYMENT_ASKED = 'storefront_payments_asked';

/**
 * The step a payment of this age has reached. Pure.
 *
 * @param int $age seconds since it was started
 * @return int 0 before the first step, else its number from 1
 */
function pg_storefront_payment_step($age)
{
    $reached = 0;

    foreach (PG_STOREFRONT_PAYMENT_STEPS as $number => $seconds) {
        if ((int) $age >= $seconds) {
            $reached = $number + 1;
        }
    }

    return $reached;
}

/**
 * The payments a question is due for, the longest overdue first. Steps missed
 * while the job did not run are made up for by one question. Pure.
 *
 * @param array $waiting rows: id, order_id, conversation_id, transaction_id, age
 * @param array $asked   row id => the step it was last asked at
 * @return array the due rows, each with its step
 */
function pg_storefront_payments_due(array $waiting, array $asked)
{
    $due = array();

    foreach ($waiting as $row) {
        $step = pg_storefront_payment_step($row['age']);

        // A row of an earlier payment is not what the order waits on.
        if (((string) $row['transaction_id'] === 'iyzico-page-' . $row['conversation_id']) && ($step > (int) ($asked[(int) $row['id']] ?? 0))) {
            $due[] = array('step' => $step, 'overdue' => (int) $row['age'] - PG_STOREFRONT_PAYMENT_STEPS[$step - 1]) + $row;
        }
    }

    usort($due, function ($a, $b) {
        return ($a['overdue'] === $b['overdue']) ? (int) $a['id'] - (int) $b['id'] : $b['overdue'] - $a['overdue'];
    });

    return $due;
}

/**
 * What the run works with outside a test.
 *
 * @return array name => callable, with those of pg_api_order_payment_io()
 */
function pg_storefront_payments_io()
{
    return array(
        // An order somebody else is settling now is left to them.
        'lock'    => function ($order_id) {
            return pg_payment_order_lock($order_id, 0);
        },
        'asked'   => function () {
            return (string) db_value("SELECT value FROM config_text WHERE name = '" . PG_STOREFRONT_PAYMENT_ASKED . "'");
        },
        'note'    => function ($text) {
            db_q('INSERT INTO config_text (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', array(PG_STOREFRONT_PAYMENT_ASKED, $text)) or output_error('Query failed.');
        },
        'clock'   => 'time',
    ) + pg_api_order_payment_io();
}

/**
 * One run: asks about the payments that are due, a few of them.
 *
 * @param array $waiting rows of the job's query: id, order_id,
 *                       conversation_id, transaction_id, age
 * @param array $io      stand-ins for pg_storefront_payments_io()
 * @return int orders placed
 */
function pg_storefront_payments_run(array $waiting, array $io = array())
{
    $io += pg_storefront_payments_io();
    $kept = json_decode((string) $io['asked'](), true);

    // Only what still waits is remembered.
    $asked = array_intersect_key(is_array($kept) ? $kept : array(), array_column($waiting, 'id', 'id'));
    $until = $io['clock']() + PG_STOREFRONT_PAYMENT_SECONDS;
    $placed = 0;
    $questions = 0;

    foreach (pg_storefront_payments_due($waiting, $asked) as $row) {
        if (($questions >= PG_STOREFRONT_PAYMENT_A_RUN) || ($io['clock']() >= $until)) {
            break;
        }

        if (!$io['lock']($row['order_id'])) {
            continue;
        }

        try {
            // Before the question: a run cut in the middle goes on with the
            // next payment.
            $asked[(int) $row['id']] = $row['step'];
            $io['note']((string) json_encode((object) $asked));
            $questions++;
            $placed += (pg_storefront_payment_unattended($row, $io) === 'placed') ? 1 : 0;
        } finally {
            $io['unlock']($row['order_id']);
        }
    }

    return $placed;
}

/**
 * Asks about one payment, under its order's payment lock. iyzico is first only
 * read: while its page is open nothing but a payment it took is acted on, as a
 * card refused there can be tried again; without an answer the order goes on
 * waiting, and the staff are told once the questions end.
 *
 * @param array $row a row of pg_storefront_payments_due()
 * @param array $io  pg_storefront_payments_io()
 * @return string placed, declined (the cart is open again), unclear, waiting,
 *                or '' when the order no longer waits on this payment
 */
function pg_storefront_payment_unattended(array $row, array $io)
{
    $order = $io['order']((int) $row['order_id']);

    if (!is_array($order) || ((string) $order['status'] !== 'incomplete') || ((string) $order['transaction_id'] !== (string) $row['transaction_id'])) {
        return '';
    }

    $says = $io['look']('pay_with_iyzico', $order, (int) round((float) $order['total']));

    if (!$says['success']) {
        if ($row['step'] < count(PG_STOREFRONT_PAYMENT_STEPS)) {
            return 'unclear';
        }

        return pg_api_order_payment_failed($order, array('unclear' => true) + $says, 'pay_with_iyzico', true, $io)['status'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');

    if (($says['status'] !== 'paid') && ((int) $row['age'] <= pg_payment_iyzico_open_seconds())) {
        return 'waiting';
    }

    return pg_storefront_payment_back($order, 'pay_with_iyzico', array(), $io)['status'];
}
