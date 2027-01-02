<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Refunds given as store credit (2026.11.0).
 *
 * A received return (pg_return_refund(), method 'credit') and a cancelled
 * order that still owes money (the order screen's refund dialog) may give the
 * refund as a card of kind 'refund' bound to the order's customer, with an
 * optional bonus percentage on top (the config_text row credit_refund_bonus,
 * '' = none). The refund itself is written as every refund is: the refunded
 * amount and an order_refunds row hold the money given back, without the
 * bonus; the card id is the refund's reference.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Highest bonus percentage the setting keeps. */
define('PG_CREDIT_REFUND_BONUS_MAX', 100);

/**
 * The bonus percentage typed in Site Settings, as it is stored: a plain
 * number with a dot, at most two decimals, capped at 100; '' for empty, zero,
 * negative or not a number (no bonus). Read as pg_parse_amount() reads
 * amounts.
 *
 * @param mixed $raw
 * @return string
 */
function pg_credit_refund_parse_bonus($raw)
{
    if (!is_scalar($raw) || (trim((string) $raw) === '')) {
        return '';
    }

    $percent = round(pg_parse_amount($raw), 2);

    if ($percent <= 0) {
        return '';
    }

    $percent = min((float) PG_CREDIT_REFUND_BONUS_MAX, $percent);

    return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
}

/**
 * The bonus percentage of the site, 0 when none is set.
 *
 * @return float
 */
function pg_credit_refund_bonus()
{
    $stored = pg_config_text('credit_refund_bonus');

    return is_numeric($stored) ? max(0.0, min((float) PG_CREDIT_REFUND_BONUS_MAX, (float) $stored)) : 0.0;
}

/**
 * What the credit card holds for a refund: the refund and the bonus on it,
 * rounded half away from zero at the smallest unit (pg_percent_of()). A bonus of 0, empty or negative
 * adds nothing; it is capped like the setting. In a currency without decimals
 * ($step 100) the bonus is whole units.
 *
 * @param int   $amount  the refund in minor units
 * @param mixed $percent the bonus percentage
 * @param int   $step    the smallest unit of the refund's currency in hundredths
 * @return int minor units
 */
function pg_credit_refund_card_amount($amount, $percent, $step = 1)
{
    $amount = (int) $amount;

    if ($amount <= 0) {
        return 0;
    }

    $percent = is_numeric($percent) ? min((float) PG_CREDIT_REFUND_BONUS_MAX, (float) $percent) : 0.0;

    if ($percent <= 0) {
        return $amount;
    }

    // The exact product, rounded half away from zero on every PHP version.
    return $amount + (int) pg_round_to_step(pg_percent_of($amount, $percent), $step);
}

/**
 * What the credit card holds when only part of a refund earns the bonus: the
 * bonus is put on at most $bonus_base (the payment money in it), the rest
 * (money gift cards or store credit paid) goes on the card as it is.
 *
 * @param int   $amount     the refund in minor units
 * @param int   $bonus_base the part of it that earns the bonus, minor units
 * @param mixed $percent    the bonus percentage
 * @param int   $step       the smallest unit of the refund's currency in hundredths
 * @return int minor units
 */
function pg_credit_refund_card_amount_on($amount, $bonus_base, $percent, $step = 1)
{
    $amount = (int) $amount;

    if ($amount <= 0) {
        return 0;
    }

    $base = max(0, min($amount, (int) $bonus_base));

    return pg_credit_refund_card_amount($base, $percent, $step) + ($amount - $base);
}

/**
 * What the credit card holds for a cancelled order's refund
 * (pg_order_cancel_refund_owed()): the bonus on the payment part only, the
 * gift card part without it, so money that was store credit already does not
 * grow each time an order paid with it is cancelled.
 *
 * @param array $owed    payment, gift_card, total (minor units)
 * @param mixed $percent the bonus percentage
 * @param int   $step    the smallest unit of the order's currency in hundredths
 * @return int minor units
 */
function pg_credit_refund_cancel_card_amount($owed, $percent, $step = 1)
{
    $total = isset($owed['total']) ? (int) $owed['total'] : 0;
    $payment = isset($owed['payment']) ? (int) $owed['payment'] : 0;

    return pg_credit_refund_card_amount_on($total, $payment, $percent, $step);
}

/**
 * The refund reference a cancelled order keeps for a refund given as store
 * credit (orders.refund_reference has no method beside it).
 *
 * @param int $card_id
 * @return string
 */
function pg_credit_refund_reference($card_id)
{
    return 'store_credit:' . (int) $card_id;
}

/**
 * The card a refund reference names, 0 when it names none (a typed one).
 *
 * @param string $reference
 * @return int
 */
function pg_credit_refund_card_id($reference)
{
    return (preg_match('/^store_credit:([1-9][0-9]*)$/', (string) $reference, $match) === 1) ? (int) $match[1] : 0;
}

/**
 * Whether an order's refund may be given as store credit: the credit columns
 * exist and the order belongs to a customer account that still exists.
 *
 * @param int $user_id the account the order belongs to
 * @return bool
 */
function pg_credit_refund_possible($user_id)
{
    if (((int) $user_id <= 0) || !pg_credit_ready()) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM user WHERE user_id = '" . (int) $user_id . "'") > 0;
}

/**
 * What the card of a refund holds in the base currency: the refund with the
 * bonus on the part that earns it (pg_credit_refund_card_amount_on(), in the
 * order's currency), turned into base at the order's own rate
 * (pg_order_card_to_base()), never today's, up to the shop currency's
 * smallest unit. null when that rate is not known: the refund cannot become
 * credit. Without $step an order in the
 * shop's own currency (rate 1.0) counts in that currency's smallest unit and
 * any other in hundredths. Pure but for the shop's currency.
 *
 * @param int        $amount     the refund, minor units of the order's currency
 * @param int        $bonus_base the part of it that earns the bonus
 * @param mixed      $percent    the bonus percentage
 * @param float|null $rate       pg_order_card_rate() of the order
 * @param int|null   $step       pg_order_money_step() of the order
 * @return int|null  base minor units
 */
function pg_credit_refund_card_base($amount, $bonus_base, $percent, $rate, $step = null)
{
    if ($step === null) {
        $step = (((float) $rate === 1.0) && defined('BASE_CURRENCY_CODE')) ? pg_currency_minor_step(BASE_CURRENCY_CODE) : 1;
    }

    return pg_order_card_to_base(pg_credit_refund_card_amount_on($amount, $bonus_base, $percent, $step), $rate, pg_shop_money_step());
}

/**
 * The refusal of a refund as store credit for an order in another currency
 * whose rate is not known.
 *
 * @return string
 */
function pg_credit_refund_rate_error()
{
    return lang('This refund cannot be given as store credit, because the exchange rate of the order\'s currency is not known.');
}

/**
 * A refund's amount as a log line or mail prints it: the plain base symbol
 * for an order in the base currency, the order's own currency otherwise
 * (the card beside it is always base).
 *
 * @param array $order  orders row
 * @param int   $amount minor units of the order's currency
 * @return string plain text
 */
function pg_credit_refund_order_money(array $order, $amount)
{
    return (pg_order_card_rate($order) === 1.0) ? pg_order_base_money_text($amount) : pg_order_money($order, $amount);
}

/**
 * The reason kept on the card of a refund. The customer reads it on their
 * account and in the credit's mail, so it is in the site's language, not in
 * the panel's of whoever gives the refund.
 *
 * @param string $order_number
 * @param int    $return_id the return request, 0 for a cancelled order
 * @return string
 */
function pg_credit_refund_reason($order_number, $return_id = 0)
{
    return pg_site_lang(function () use ($order_number, $return_id) {
        return ((int) $return_id > 0)
            ? lang(array('string' => 'Refund of return request #{var:1} of order #{var:2}', 'vars' => array((int) $return_id, (string) $order_number)))
            : lang(array('string' => 'Refund of cancelled order #{var:1}', 'vars' => array((string) $order_number)));
    });
}

/**
 * Issues the card of a refund: kind 'refund', never expiring, the site's
 * bonus on top of the part that earns it, in the base currency at the
 * order's rate (pg_credit_refund_card_base()).
 *
 * @param int        $user_id    the order's customer
 * @param int        $amount     the refund, minor units of the order's currency
 * @param string     $reason     what the card is for (kept on the card)
 * @param int        $issued_by  the staff member
 * @param int        $bonus_base the part of the refund that earns the bonus (the
 *                               payment money in it), minor units
 * @param float|null $rate       pg_order_card_rate() of the order; null writes no card
 * @param int|null   $step       pg_order_money_step() of the order (pg_credit_refund_card_base())
 * @return array card_id (0 when nothing was written), credit (base minor units)
 */
function pg_credit_refund_issue($user_id, $amount, $reason, $issued_by, $bonus_base, $rate = 1.0, $step = null)
{
    $credit = (int) pg_credit_refund_card_base($amount, $bonus_base, pg_credit_refund_bonus(), $rate, $step);

    if ($credit <= 0) {
        return array('card_id' => 0, 'credit' => 0);
    }

    $card_id = (int) pg_credit_issue((int) $user_id, $credit, 'refund', $reason, 0, (int) $issued_by);

    return array('card_id' => $card_id, 'credit' => ($card_id > 0) ? $credit : 0);
}

/**
 * The body of the mail that tells a customer the refund of a cancelled order
 * was given as store credit.
 *
 * @param array $data customer, order_number, amount, credit (plain text),
 *                    from_name
 * @return string HTML
 */
function pg_credit_refund_cancel_mail_body($data)
{
    $customer = isset($data['customer']) ? (string) $data['customer'] : '';
    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Your refund was made')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'The refund of {var:2} for your cancelled order #{var:1} was added to your account as store credit of {var:3}. It is used at checkout when you are signed in.',
            'vars'   => array(
                isset($data['order_number']) ? (string) $data['order_number'] : '',
                isset($data['amount']) ? (string) $data['amount'] : '',
                isset($data['credit']) ? (string) $data['credit'] : '')))))
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h(isset($data['from_name']) ? (string) $data['from_name'] : '') . '</p>'
        . '</div></body></html>';
}

/**
 * What of the payment money a cancelled order owes went back already, as a
 * payment out of a till recorded for the order. What the order's refunds count
 * as money given back comes off it: such a payment may only record one of
 * them, unless the order in time says that it is none (erp_order_paid_back_apart()).
 * Pure.
 *
 * @param int $paid_out the payments out recorded for the order
 * @param int $refunded orders.refunded_amount
 * @param int $credit   the part of it given as store credit
 * @param int $owed     the payment money the order still owes
 * @param array $told   erp_order_paid_back_apart()
 * @return int minor units, never above what is owed
 */
function pg_credit_refund_sent_part($paid_out, $refunded, $credit, $owed, array $told = array())
{
    $counted = max(0, (int) $refunded - max(0, (int) $credit));
    $beyond = (int) $paid_out - $counted - (int) ($told['waits'] ?? 0);

    return max(0, min((int) $owed, max($beyond, (int) ($told['apart'] ?? 0))));
}

/**
 * What store credit may give of what a cancelled order owes: all of it but
 * the payment money that a payment out of a till gave back already
 * (pg_credit_refund_sent_part()). A cancellation's plan reads the same part
 * (pg_order_cancel_paid_back()).
 *
 * @param array $order orders row with its id
 * @param array $owed  pg_order_cancel_refund_owed()
 * @return array payment, gift_card, total and sent (minor units)
 */
function pg_credit_refund_cancel_owed(array $order, array $owed)
{
    $order_id = (int) ($order['id'] ?? 0);
    $sent = 0;

    // Asked with the ERP off too: what it recorded as paid back stays paid
    // back. An order without such a payment loads nothing of it.
    if (($order_id > 0) && ((int) $owed['payment'] > 0) && pg_schema_has('erp_cash_transactions', 'order_id')
        && db_value("SELECT 1 FROM erp_cash_transactions WHERE order_id = '" . $order_id . "' AND direction = 'out' AND doc_type = 'payment' LIMIT 1")) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        // The rate of an order charged in another currency, for a caller's
        // row that does not carry it.
        if (pg_order_charged_ready() && (!array_key_exists('charged_currency', $order) || !array_key_exists('charged_rate', $order) || !array_key_exists('order_date', $order))) {
            $order = (array) db_item("SELECT charged_currency, charged_rate, order_date FROM orders WHERE id = '" . $order_id . "'") + $order;
        }

        $money = erp_order_invoice_currency($order, erp_base_currency());
        $paid_out = array_sum(array_column(erp_store_credit_receipts($order_id, $money['currency'], (float) $money['rate']), 'out'));

        if ($paid_out > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/paid_back_apart.php');
            $sent = pg_credit_refund_sent_part($paid_out, (int) round((float) ($order['refunded_amount'] ?? 0)),
                pg_schema_has('order_refunds', 'refund_type') ? erp_store_credit_refunded($order_id) : 0, (int) $owed['payment'],
                erp_order_paid_back_apart($order, $money['currency'], (float) $money['rate']));
        }
    }

    return array(
        'payment'   => (int) $owed['payment'] - $sent,
        'gift_card' => (int) $owed['gift_card'],
        'total'     => (int) $owed['total'] - $sent,
        'sent'      => $sent,
    );
}

/**
 * Why a cancelled order's refund cannot be given as store credit when a
 * payment out of a till gave all of it back.
 *
 * @return string plain text the caller escapes
 */
function pg_credit_refund_sent_text()
{
    return lang('The money of this order was paid back already. Mark the refund as processed instead.');
}

/**
 * Gives what a cancelled order still owes (pg_order_cancel_refund_owed(): the
 * payment money left and the gift card part) as store credit, and marks the
 * order's refund as processed with the card as its reference.
 *
 * The refund status moves first, guarded by the states that owe money, so a
 * second click or a second person finds nothing to give; when no card can be
 * written it goes back. The payment money given is added to the refunded
 * amount with an order_refunds row of type 'credit' (transaction_id the card
 * id), as a refund of the payment would be; payment money a till paid back
 * already (pg_credit_refund_cancel_owed()) is not given again and gets a row
 * of type 'refund'; the gift card part has no
 * refunded amount to add to and gets a row of type 'return_gift_card'
 * (pg_credit_refund_cancel_rows()). It runs under the order's payment refund
 * lock (pg_payment_refund_lock_name()), waiting for a refund under way. With
 * the ERP on, the customer's account gets its opposite entries in the same
 * transaction (erp_store_credit_cancelled_given()); books that refuse them
 * put the status back and leave no card.
 *
 * @param int $order_id
 * @param int $staff_id the staff member
 * @param int|null $shown what the staff member was told the order owes;
 *                        another amount now gives nothing
 * @param bool|int|null $money_elsewhere the confirmation that part of the
 *                        payment money already pays another invoice
 *                        (pg_refund_elsewhere_asks())
 * @return array ok, error, card_id, amount, credit, mailed; without that
 *               confirmation also code 'money_elsewhere' and elsewhere
 *               (pg_refund_elsewhere()); code 'refund_unclear' and attempt
 *               (its id) while a refund attempt of the order is open; code
 *               'order_busy' while it is being restored
 */
function pg_credit_refund_cancelled_order($order_id, $staff_id, $shown = null, $money_elsewhere = null)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'card_id' => 0, 'amount' => 0, 'credit' => 0, 'mailed' => false);
    };

    // Against a restore of the order first: one that had looked before the
    // credit was given would take the order back with its money gone.
    if (!pg_order_cancel_lock((int) $order_id)) {
        return array('code' => 'order_busy') + $fail(pg_order_cancel_busy_message());
    }

    // Then under the order's payment refund lock, which every refund that
    // adds to refunded_amount takes: the money owed is read after any refund
    // under way has written its amount. No return lock is taken after it, so
    // the order every caller keeps (return lock, then payment lock) holds.
    $lock = pg_payment_refund_lock_name((int) $order_id);

    if (!pg_payment_refund_locks_take(array($lock), pg_payment_refund_lock_wait())) {
        pg_order_cancel_unlock((int) $order_id);

        return $fail(lang('A refund is being sent for this order. Try again in a moment.'));
    }

    $result = pg_credit_refund_cancelled_order_locked($order_id, $staff_id, $fail, $shown, $money_elsewhere);

    pg_payment_refund_locks_release(array($lock));
    pg_order_cancel_unlock((int) $order_id);

    if ($result['ok']) {
        $result['mailed'] = pg_credit_refund_cancel_mail($result['order'], $result['amount'], $result['credit']);
    }

    unset($result['order']);

    return $result;
}

/**
 * pg_credit_refund_cancelled_order()'s work, run while the caller holds the
 * order's payment refund lock. The mail is left to the caller, once the lock
 * is let go.
 *
 * @param int      $order_id
 * @param int      $staff_id
 * @param callable $fail     builds the refusal
 * @param int|null $shown
 * @param bool|int|null $money_elsewhere
 * @return array as pg_credit_refund_cancelled_order(), plus order (the row
 *               read, for the mail) when ok
 */
function pg_credit_refund_cancelled_order_locked($order_id, $staff_id, $fail, $shown = null, $money_elsewhere = null)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!$order || !array_key_exists('refund_status', $order)) {
        return $fail(lang('Order not found.'));
    }

    if (((string) $order['status'] !== 'cancelled') || !in_array((string) $order['refund_status'], array('manual_required', 'failed', 'pending'), true)) {
        return $fail(lang('This order is not waiting for a refund.'));
    }

    // An attempt nobody knows the end of may have sent this money already.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $attempt = pg_refund_attempt_open((int) $order['id']);

    if ($attempt !== null) {
        return array('code' => 'refund_unclear', 'attempt' => (int) $attempt['id']) + $fail(pg_refund_attempt_held_text($order, $attempt));
    }

    // A counter sale's user_id is the cashier: the credit is its buyer's.
    $account_id = pg_order_rights_user_id($order);

    if (!pg_credit_refund_possible($account_id)) {
        return $fail(lang('This order has no customer account to give store credit to.'));
    }

    $owed = pg_order_cancel_refund_owed($order);
    $amount = (int) $owed['total'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
    $changed = pg_order_refund_shown_refusal($order, $amount, $shown);

    if ($changed !== '') {
        return $fail($changed);
    }

    if ($amount <= 0) {
        return $fail(lang('The refund amount must be greater than 0.'));
    }

    // What a till paid back already is recorded with the refund, not given
    // a second time.
    $owed = pg_credit_refund_cancel_owed($order, $owed);
    $amount = (int) $owed['total'];

    if ($amount <= 0) {
        return $fail(pg_credit_refund_sent_text());
    }

    // Money a return freed can pay a later invoice by now: given as store
    // credit as well, it would be used twice.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $elsewhere = pg_refund_elsewhere((int) $order['id'], (int) $owed['payment']);

    if (pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)) {
        return array('code' => 'money_elsewhere', 'elsewhere' => $elsewhere) + $fail(pg_refund_elsewhere_text($elsewhere));
    }

    // The credit is kept in the base currency, at the order's own rate.
    $rate = pg_order_card_rate($order);

    if ($rate === null) {
        return $fail(pg_credit_refund_rate_error());
    }

    // With the ERP on, store credit goes on the customer's account as well.
    // The order's invoicing lock is held until the refund is written: an
    // invoice written meanwhile is either found below or finds the refund.
    $erp_on = defined('ERP_ENABLED') && ERP_ENABLED;
    $erp_lock = 0;

    if ($erp_on) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        $erp_lock = erp_order_invoice_lock((int) $order['id']);

        if ($erp_lock === 0) {
            return $fail(erp_notice_text(erp_notice_key('order_busy')));
        }
    }

    $release = function () use ($order, $erp_lock) {
        if ($erp_lock === 1) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            erp_order_invoice_lock((int) $order['id'], false);
        }
    };

    $now = time();

    db("UPDATE orders SET
            refund_status = 'refunded',
            refunded_at   = '" . $now . "',
            " . pg_order_touch_sql() . "
        WHERE (id = '" . (int) $order['id'] . "') AND (refund_status IN ('manual_required', 'failed', 'pending'))");

    if (mysqli_affected_rows(db::$con) < 1) {
        $release();

        return $fail(lang('This order is not waiting for a refund.'));
    }

    $unmove = function () use ($order, $now) {
        db("UPDATE orders SET refund_status = '" . e((string) $order['refund_status']) . "', refunded_at = '" . (int) $order['refunded_at'] . "', " . pg_order_touch_sql() . "
            WHERE (id = '" . (int) $order['id'] . "') AND (refund_status = 'refunded') AND (refunded_at = '" . $now . "')");
    };

    $payment = min($amount, (int) $owed['payment']);

    // The account's entries come first and are committed with the card and
    // the refund rows: books that refuse them leave no card behind.
    if ($erp_on) {
        $erp_accounts = erp_store_credit_order_accounts($order);

        // The accounts are locked before the transaction's first plain read,
        // which fixes what the later ones see: a receipt committed during
        // the wait has to be counted.
        if (!erp_tx_begin() || !erp_lock_rows('erp_accounts', $erp_accounts)
            || !erp_store_credit_cancelled_given($order, $amount - $payment, $payment, (int) $staff_id)) {
            $erp_error = erp_db_error();
            erp_tx_rollback();
            $unmove();
            $release();

            return $fail(trim(lang('The store credit could not be written.') . ' ' . $erp_error));
        }
    }

    $order_number = pg_order_log_number($order);
    $issued = pg_credit_refund_issue($account_id, $amount,
        pg_credit_refund_reason($order_number), (int) $staff_id, (int) $owed['payment'], $rate, pg_order_money_step((int) $order['id']));

    if ($issued['card_id'] <= 0) {
        if ($erp_on) {
            erp_tx_rollback();
        }

        $unmove();
        $release();

        return $fail(lang('The store credit could not be written.'));
    }

    db("UPDATE orders SET refund_reference = '" . e(pg_credit_refund_reference($issued['card_id'])) . "', " . pg_order_touch_sql() . "
        WHERE id = '" . (int) $order['id'] . "'");

    if ($payment + $owed['sent'] > 0) {
        db("UPDATE orders SET refunded_amount = COALESCE(refunded_amount, 0) + " . ($payment + $owed['sent']) . ", " . pg_order_touch_sql() . " WHERE id = '" . (int) $order['id'] . "'");
    }

    $has_notes = pg_schema_has('order_refunds', 'notes');

    if ($owed['sent'] > 0) {
        db("INSERT INTO order_refunds (order_id, amount_cents, refund_type" . ($has_notes ? ', notes' : '') . ", created_at)
            VALUES ('" . (int) $order['id'] . "', '" . (int) $owed['sent'] . "', 'refund'" . ($has_notes ? ", 'Paid back from a till'" : '') . ", NOW())");
    }

    foreach (pg_credit_refund_cancel_rows($amount, $payment) as $refund_row) {
        db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id" . ($has_notes ? ', notes' : '') . ", created_at)
            VALUES ('" . (int) $order['id'] . "', '" . (int) $refund_row[0] . "', '" . e($refund_row[1]) . "', '" . (int) $issued['card_id'] . "'"
            . ($has_notes ? ", '" . e('Store credit #' . (int) $issued['card_id']) . "'" : '') . ", NOW())");
    }

    if ($erp_on && !erp_tx_commit()) {
        erp_tx_rollback();
        $unmove();
        $release();

        return $fail(lang('The store credit could not be written.'));
    }

    // The cards' part is not in the order's refunded amount.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');
    pg_order_refund_announce((int) $order['id'], $payment + (int) $owed['sent']);

    $release();

    log_activity(lang(array(
        'string' => 'The refund of {var:1} for order #{var:2} was given as store credit of {var:3}.',
        'vars'   => array(pg_credit_refund_order_money($order, $amount), $order_number, pg_order_log_money($issued['credit'])))));
    pg_refund_elsewhere_log($order_number, $elsewhere);

    return array(
        'ok'      => true,
        'error'   => '',
        'card_id' => $issued['card_id'],
        'amount'  => $amount,
        'credit'  => $issued['credit'],
        'mailed'  => false,
        'order'   => $order,
    );
}

/**
 * The order_refunds rows of a cancelled order's refund given as store
 * credit: the payment money as a 'credit' row, the gift card part as a
 * 'return_gift_card' row, which pg_order_gift_card_owed() subtracts, as a
 * return's refund writes it. One row of the whole amount left the gift card
 * part owed, so after a restore a return or a second cancellation gave it
 * as credit again. A part of 0 has no row. Pure.
 *
 * @param int $amount  the refund in minor units
 * @param int $payment the payment money in it, minor units
 * @return array list of array(amount, refund_type)
 */
function pg_credit_refund_cancel_rows($amount, $payment)
{
    $amount = max(0, (int) $amount);
    $payment = max(0, min($amount, (int) $payment));
    $rows = array();

    if ($payment > 0) {
        $rows[] = array($payment, 'credit');
    }

    if ($amount - $payment > 0) {
        $rows[] = array($amount - $payment, 'return_gift_card');
    }

    return $rows;
}

/**
 * Where the e-mail of a cancelled order's refund given as store credit goes,
 * '' when none can be sent.
 *
 * @param int $order_id
 * @return string
 */
function pg_credit_refund_cancel_mail_to($order_id)
{
    if (!defined('EMAIL_ADDRESS') || (EMAIL_ADDRESS === '')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    return pg_order_mail_address((int) $order_id);
}

/**
 * Tells the customer of a cancelled order that its refund became store
 * credit, at pg_credit_refund_cancel_mail_to(), through the mail queue.
 *
 * @param array $order  orders row
 * @param int   $amount the refund in minor units
 * @param int   $credit the card in minor units
 * @return bool sent or queued
 */
function pg_credit_refund_cancel_mail(array $order, $amount, $credit)
{
    $to = pg_credit_refund_cancel_mail_to((int) ($order['id'] ?? 0));

    if ($to === '') {
        return false;
    }

    $customer = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
    $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
        ? ORGANIZATION_NAME
        : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');
    $order_number = pg_order_log_number($order);

    // Staff give the credit from the panel: the mail speaks the customer's
    // language, not theirs.
    $mail = pg_order_mail_lang($order, function () use ($order, $amount, $credit, $customer, $order_number, $from_name) {
        return array(
            'subject' => lang(array('string' => 'Your refund for order #{var:1}', 'vars' => array($order_number))),
            'body'    => pg_credit_refund_cancel_mail_body(array(
                'customer'     => $customer,
                'order_number' => $order_number,
                'amount'       => pg_credit_refund_order_money($order, $amount),
                'credit'       => pg_order_base_money_text($credit),
                'from_name'    => $from_name,
            )),
        );
    });

    return (bool) email(array(
        'to'                 => $to,
        'to_name'            => $customer,
        'from_name'          => $from_name,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}
