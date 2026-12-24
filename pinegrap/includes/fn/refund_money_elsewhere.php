<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund of money that already pays another invoice.
 *
 * What a return left on its ERP invoice can be freed and allocated to a later
 * invoice of the account (includes/erp/over_allocated.php). The order still
 * reads as paid and not refunded, so its refund would give the same money a
 * second time. Every door that gives an order's money back asks
 * pg_refund_elsewhere() before anything moves: without a confirmation it is
 * refused with the invoices and the amounts, and the panel then asks once
 * more in its confirm dialog.
 *
 * With the ERP off nothing is asked and nothing is queried.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ------------------------------------------------------------- the figures */

/**
 * How much of a refund is money that stands elsewhere: what the refund takes
 * beyond the money that is still there for it. 100 paid and 40 put on another
 * invoice leave 60, so a refund of 60 is 0 and one of 70 is 10. Pure.
 *
 * @param int $paid      what was paid for the order
 * @param int $given     what went back already
 * @param int $elsewhere what of it stands on other invoices
 * @param int $amount    what this refund gives back
 * @return int minor units, never negative
 */
function pg_refund_elsewhere_part($paid, $given, $elsewhere, $amount)
{
    $elsewhere = max(0, (int) $elsewhere);
    $free = max(0, (int) $paid - max(0, (int) $given) - $elsewhere);

    return max(0, min($elsewhere, (int) $amount - $free));
}

/**
 * The part of a refund that stands on other invoices, from the rows read.
 *
 * Counted in the currency the money came in: the receipts' when all of them
 * share one, else the order's. An order of 100.00 EUR paid with 112.00 USD
 * is 112.00 there, and a refund of 50.00 EUR is 56.00.
 *
 * A receipt that no record ties to the order may pay several customers'
 * orders at once: what of it pays another invoice counts only as far as this
 * order's payment is no longer on the order's own invoice or unallocated.
 * Pure.
 *
 * @param array $receipts rows with currency, amount, amount_base, own (on the
 *                        order's invoices), foreign (true: recorded for
 *                        another order, so only 'own' is this order's) and
 *                        others (rows with id, full_number, amount; the
 *                        newest allocation first)
 * @param array $order    currency, rate (home units per unit, 0 not known),
 *                        total, refunded
 * @param array $payouts  payments recorded for the order in the ERP: currency,
 *                        amount, amount_base
 * @param array $refund   amount, currency, amount_base; payout true when it
 *                        is itself a payment recorded in the ERP, which may
 *                        be the record of a refund the order knows already
 * @return array amount, currency, invoices (rows with id, full_number, amount:
 *               what stands there)
 */
function pg_refund_elsewhere_count(array $receipts, array $order, array $payouts, array $refund)
{
    $nothing = array('amount' => 0, 'currency' => (string) $order['currency'], 'invoices' => array());
    $currencies = array_values(array_unique(array_column($receipts, 'currency')));

    if (empty($receipts) || ((int) $order['total'] <= 0)) {
        return $nothing;
    }

    $currency = (count($currencies) === 1) ? (string) $currencies[0] : (string) $order['currency'];
    $order_rate = (float) $order['rate'];
    $received = (int) array_sum(array_column($receipts, 'amount'));
    $received_base = (int) array_sum(array_column($receipts, 'amount_base'));

    // Units of $currency one unit of the order's is worth: what was really
    // taken for the order, and not less than the rates say, as a part of the
    // payment may have no receipt.
    $scale = 1.0;

    if ($currency !== (string) $order['currency']) {
        $scale = max($received / (int) $order['total'], (($received > 0) && ($received_base > 0)) ? $order_rate * $received / $received_base : 0.0);
    }

    $in = function ($row) use ($currency, $order, $order_rate, $scale, $received, $received_base) {
        if ((string) $row['currency'] === $currency) {
            return (int) $row['amount'];
        }

        if ((string) $row['currency'] === (string) $order['currency']) {
            return (int) round((int) $row['amount'] * $scale);
        }

        if ($currency === (string) $order['currency']) {
            return ($order_rate > 0) ? (int) round((int) $row['amount_base'] / $order_rate) : (int) $row['amount_base'];
        }

        return ($received_base > 0) ? (int) round((int) $row['amount_base'] * $received / $received_base) : 0;
    };
    // A part of a receipt, at the receipt's own worth.
    $share = function ($receipt, $amount) use ($in) {
        return ((int) $receipt['amount'] > 0) ? (int) round($in($receipt) * (int) $amount / (int) $receipt['amount']) : 0;
    };

    $paid = (int) round((int) $order['total'] * $scale);
    $stays = 0;
    $others = array();

    foreach ($receipts as $receipt) {
        $stays += $share($receipt, (int) $receipt['own']);

        if (!empty($receipt['foreign'])) {
            continue;
        }

        $there = 0;

        foreach ($receipt['others'] as $other) {
            $there += (int) $other['amount'];
            $others[] = array('id' => (int) $other['id'], 'full_number' => (string) $other['full_number'], 'amount' => $share($receipt, (int) $other['amount']));
        }

        $stays += $share($receipt, max(0, (int) $receipt['amount'] - (int) $receipt['own'] - $there));
    }

    $elsewhere = min((int) array_sum(array_column($others, 'amount')), max(0, $paid - $stays));

    if ($elsewhere <= 0) {
        return $nothing;
    }

    $paid_out = 0;

    foreach ($payouts as $payout) {
        $paid_out += $in($payout);
    }

    // One refund is known to the order and to the ERP's tills: the larger
    // figure is what went back, never their sum.
    $given = max((int) round(max(0, (int) $order['refunded']) * $scale), $paid_out);
    $amount = $in($refund);

    if (!empty($refund['payout'])) {
        $amount = max(0, $paid_out + $amount - $given);
    }

    $part = pg_refund_elsewhere_part($paid, $given, $elsewhere, $amount);

    if ($part <= 0) {
        return $nothing;
    }

    // The newest allocations are the ones the order's money went to.
    $invoices = array();
    $left = $elsewhere;

    foreach ($others as $other) {
        $take = min($left, $other['amount']);

        if ($take <= 0) {
            continue;
        }

        if (!isset($invoices[$other['id']])) {
            $invoices[$other['id']] = array('amount' => 0) + $other;
        }

        $invoices[$other['id']]['amount'] += $take;
        $left -= $take;
    }

    return array('amount' => $part, 'currency' => $currency, 'invoices' => array_values($invoices));
}

/**
 * The part of a refund that already pays other invoices.
 *
 * @param int   $order_id
 * @param int   $amount  what the refund gives back of the order's payment
 *                       money (never its gift card part), minor units
 * @param array $payout  a payment recorded in the ERP instead of a refund of
 *                       the order: currency and amount_base; empty for the
 *                       order's own refunds, which are in its currency
 * @return array amount (0: nothing to ask), currency, invoices
 *               (pg_refund_elsewhere_count())
 */
function pg_refund_elsewhere($order_id, $amount, array $payout = array())
{
    $nothing = array('amount' => 0, 'currency' => '', 'invoices' => array());
    $order_id = (int) $order_id;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || ($order_id <= 0) || ((int) $amount <= 0)) {
        return $nothing;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order)) {
        return $nothing;
    }

    $own = array_map('intval', array_column((array) db_items("SELECT id FROM erp_invoices
        WHERE (order_id = '" . $order_id . "' AND direction = 'sales' AND doc_type = 'invoice')
           OR id = '" . (int) ($order['erp_invoice_id'] ?? 0) . "'"), 'id'));
    $linked = erp_overdue_column_exists('erp_cash_transactions', 'order_id');
    $not_reversed = "NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)";
    $ties = array();

    if (!empty($own)) {
        $ties[] = "t.id IN (SELECT s.account_txn_id FROM erp_settlements s WHERE s.invoice_id IN (" . implode(',', $own) . "))";
    }

    if ($linked) {
        $ties[] = "c.order_id = '" . $order_id . "'";
    }

    $receipts = array();

    foreach ($ties as $tie) {
        foreach ((array) db_items("SELECT t.id AS txn_id, c.amount, c.amount_base, c.currency, c.exchange_rate, " . ($linked ? 'c.order_id' : '0 AS order_id') . "
            FROM erp_cash_transactions c
            INNER JOIN erp_account_transactions t ON t.doc_type = 'collection' AND t.doc_id = c.id
            WHERE c.direction = 'in' AND c.doc_type = 'collection' AND " . $not_reversed . " AND " . $tie) as $row) {
            $receipts[(int) $row['txn_id']] = array(
                'currency' => erp_order_flow_money_currency($row),
                'amount' => (int) $row['amount'],
                'amount_base' => (int) $row['amount_base'],
                'own' => 0,
                'foreign' => !in_array((int) $row['order_id'], array(0, $order_id), true),
                'others' => array(),
            );
        }
    }

    if (empty($receipts)) {
        return $nothing;
    }

    foreach ((array) db_items("SELECT s.account_txn_id, s.invoice_id, s.amount, i.full_number
        FROM erp_settlements s
        INNER JOIN erp_invoices i ON i.id = s.invoice_id
        WHERE s.account_txn_id IN (" . implode(',', array_keys($receipts)) . ")
        ORDER BY s.id DESC") as $row) {
        if (in_array((int) $row['invoice_id'], $own, true)) {
            $receipts[(int) $row['account_txn_id']]['own'] += (int) $row['amount'];
        } else {
            $receipts[(int) $row['account_txn_id']]['others'][] = array('id' => (int) $row['invoice_id'], 'full_number' => (string) $row['full_number'], 'amount' => (int) $row['amount']);
        }
    }

    $payouts = array();

    foreach ($linked ? (array) db_items("SELECT c.amount, c.amount_base, c.currency, c.exchange_rate FROM erp_cash_transactions c
        WHERE c.order_id = '" . $order_id . "' AND c.direction = 'out' AND c.doc_type = 'payment' AND " . $not_reversed) : array() as $row) {
        $payouts[] = array('currency' => erp_order_flow_money_currency($row), 'amount' => (int) $row['amount'], 'amount_base' => (int) $row['amount_base']);
    }

    $money = erp_order_invoice_currency($order, erp_base_currency());

    return pg_refund_elsewhere_count(array_values($receipts), array(
        'currency' => $money['currency'],
        'rate' => $money['rate'],
        'total' => (int) $order['total'],
        // A cancelled order whose refund was made or recorded gave all of it
        // back; refunded_amount does not show a payment the service voided.
        'refunded' => (((string) $order['status'] === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'refunded'))
            ? (int) $order['total'] : (int) ($order['refunded_amount'] ?? 0),
    ), $payouts, array(
        'amount' => (int) $amount,
        'currency' => (string) ($payout['currency'] ?? $money['currency']),
        'amount_base' => (int) ($payout['amount_base'] ?? 0),
        'payout' => !empty($payout),
    ));
}

/**
 * The same for a cancellation at the site's own setting, before it is made:
 * only a cancel that voids the payment gives money back
 * (process_order_cancellation()).
 *
 * @param int $order_id
 * @return array pg_refund_elsewhere()
 */
function pg_refund_elsewhere_cancel($order_id)
{
    $auto_refund = defined('ECOMMERCE_ORDER_CANCEL_AUTO_REFUND') && ECOMMERCE_ORDER_CANCEL_AUTO_REFUND === true;
    $order = $auto_refund ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!is_array($order)) {
        return array('amount' => 0, 'currency' => '', 'invoices' => array());
    }

    $plan = pg_order_cancel_payment_plan($order['total'], $order['refunded_amount'] ?? 0, $order['payment_method'], (string) ($order['transaction_id'] ?? ''),
        pg_payment_cancel_driver($order), true, isset($order['paid_at']) ? (int) $order['paid_at'] : null, pg_order_card_uncharged($order));

    return pg_refund_elsewhere($order_id, ($plan['action'] === 'void') ? $plan['remaining'] : 0);
}

/* ---------------------------------------------------------------- the words */

/**
 * An amount with its sign and its currency's code: a sign alone does not say
 * which dollar it is. Plain text.
 *
 * @param int    $amount   minor units
 * @param string $currency
 * @return string
 */
function pg_refund_elsewhere_money($amount, $currency)
{
    $text = erp_money_out_currency((int) $amount, $currency);
    $code = strtoupper(trim((string) $currency));

    return (($code === '') || (strpos($text, $code) !== false)) ? $text : $text . ' ' . $code;
}

/**
 * The invoices and what stands on them, for a sentence: at most five by
 * number, the rest by count. Plain text.
 *
 * @param array $found pg_refund_elsewhere()
 * @return string
 */
function pg_refund_elsewhere_names(array $found)
{
    $names = array();

    foreach (array_slice($found['invoices'], 0, 5) as $invoice) {
        $names[] = $invoice['full_number'] . ' (' . pg_refund_elsewhere_money((int) $invoice['amount'], $found['currency']) . ')';
    }

    $more = count($found['invoices']) - count($names);

    return implode(', ', $names) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');
}

/**
 * Why a refund waits for a confirmation: how much of it already pays which
 * invoices, and what they show when it is made anyway. Plain text.
 *
 * @param array $found pg_refund_elsewhere()
 * @return string '' when nothing stands elsewhere
 */
function pg_refund_elsewhere_text(array $found)
{
    if ((int) $found['amount'] <= 0) {
        return '';
    }

    $one = (count($found['invoices']) === 1);

    return lang(array(
        'string' => $one
            ? '{var:1} of the money to be given back already pays another invoice: {var:2}.'
            : '{var:1} of the money to be given back already pays other invoices: {var:2}.',
        'vars' => array(pg_refund_elsewhere_money((int) $found['amount'], $found['currency']), pg_refund_elsewhere_names($found)),
    )) . ' ' . ($one
        ? lang('That invoice still counts it as paid after the refund, until the allocation is removed from it in the ERP.')
        : lang('Those invoices still count it as paid after the refund, until the allocations are removed from them in the ERP.'));
}

/**
 * Whether a refund still has to be confirmed. The panel's answer carries the
 * amount it was asked about: another one now asks again. An application says
 * yes with true, as nothing of a screen's age is behind it. Pure.
 *
 * @param array         $found     pg_refund_elsewhere()
 * @param bool|int|null $confirmed true, the amount confirmed, or null / false
 * @return bool
 */
function pg_refund_elsewhere_asks(array $found, $confirmed)
{
    if (((int) $found['amount'] <= 0) || ($confirmed === true)) {
        return false;
    }

    return !is_int($confirmed) || ($confirmed !== (int) $found['amount']);
}

/**
 * The confirmation a panel form carries.
 *
 * @param array $post
 * @return int|null
 */
function pg_refund_elsewhere_posted(array $post)
{
    $value = $post['confirm_money_elsewhere'] ?? null;

    return (is_string($value) && (preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1)) ? (int) $value : null;
}

/**
 * One activity line for a refund made although its money pays other invoices:
 * who confirmed it is the line's user.
 *
 * @param string $order_number
 * @param array  $found    pg_refund_elsewhere()
 * @param string $log_user '' for the signed-in person
 * @return void
 */
function pg_refund_elsewhere_log($order_number, array $found, $log_user = '')
{
    if ((int) $found['amount'] <= 0) {
        return;
    }

    log_activity(pg_staff_lang(function () use ($order_number, $found) {
        return lang(array(
            'string' => 'Refund of order #{var:1}: {var:2} of it already pays invoice {var:3}; confirmed and refunded all the same.',
            'vars' => array((string) $order_number, pg_refund_elsewhere_money((int) $found['amount'], $found['currency']), pg_refund_elsewhere_names($found)),
        ));
    }), $log_user);
}

/* -------------------------------------------------------- the panel's question */

/**
 * Keeps, for the screen's next load, the form that was refused for want of a
 * confirmation, so the screen asks and sends the same form again. One per
 * session; a later refusal replaces it.
 *
 * @param string $screen the script that takes the form, such as view_return.php
 * @param int    $id     the record the screen is open on
 * @param array  $post   the form as posted
 * @param array  $found  pg_refund_elsewhere()
 * @param array  $ask    title and button
 * @return void
 */
function pg_refund_elsewhere_keep($screen, $id, array $post, array $found, array $ask)
{
    unset($post['token'], $post['confirm_money_elsewhere']);

    $_SESSION['software']['refund_money_elsewhere'] = array(
        'screen' => (string) $screen,
        'id' => (int) $id,
        'post' => $post,
        'amount' => (int) $found['amount'],
        'question' => pg_refund_elsewhere_text($found),
        'title' => (string) $ask['title'],
        'button' => (string) $ask['button'],
    );
}

/**
 * The kept form of a screen, taken out of the session so it is asked once.
 *
 * @param string $screen
 * @param int    $id
 * @return array|null
 */
function pg_refund_elsewhere_take($screen, $id)
{
    $kept = $_SESSION['software']['refund_money_elsewhere'] ?? null;

    if (!is_array($kept) || ((string) ($kept['screen'] ?? '') !== (string) $screen) || ((int) ($kept['id'] ?? 0) !== (int) $id)) {
        return null;
    }

    unset($_SESSION['software']['refund_money_elsewhere']);

    return $kept;
}

/**
 * A posted form as hidden fields, lists included. Pure.
 *
 * @param array  $post
 * @param string $within the list the names stand in, '' at the top
 * @return string
 */
function pg_refund_elsewhere_fields(array $post, $within = '')
{
    $output = '';

    foreach ($post as $name => $value) {
        $name = ($within === '') ? (string) $name : $within . '[' . $name . ']';

        if (is_array($value)) {
            $output .= pg_refund_elsewhere_fields($value, $name);
        } elseif (is_scalar($value)) {
            $output .= '
            <input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '" autocomplete="off">';
        }
    }

    return $output;
}

/**
 * The question of a screen whose refund was refused: the same form, hidden,
 * with the confirmation in it, and the script that asks in the panel's
 * confirm dialog and sends it on a yes. Pure.
 *
 * @param array|null $kept  pg_refund_elsewhere_take()
 * @param string     $token get_token_field()
 * @return string '' when nothing was kept
 */
function pg_refund_elsewhere_markup($kept, $token)
{
    if (!is_array($kept)) {
        return '';
    }

    $ask = array(
        'title' => (string) $kept['title'],
        'message' => (string) $kept['question'],
        'confirmText' => (string) $kept['button'],
        // "Cancel" beside "Cancel Order" would not say which is which.
        'cancelText' => lang('Not now'),
        'variant' => 'warning',
        'look' => 'a',
        'afterClose' => true,
    );

    return '<form method="post" action="' . h($kept['screen']) . '" id="refund-elsewhere-form" class="d-none">
            ' . $token . pg_refund_elsewhere_fields((array) $kept['post']) . '
            <input type="hidden" name="confirm_money_elsewhere" value="' . (int) $kept['amount'] . '" autocomplete="off">
        </form>
        <script>
        (function () {
            // Part of the money to be given back pays another invoice: the
            // form goes again only after a yes here.
            var ask = ' . json_encode($ask, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
            function run() {
                var form = document.getElementById("refund-elsewhere-form");
                if (!form) { return; }
                var answer = (typeof window.pgConfirm === "function")
                    ? window.pgConfirm(ask)
                    : Promise.resolve(window.confirm(ask.message + "\n\n" + ask.title));
                answer.then(function (ok) {
                    if (ok) { form.submit(); }
                });
            }
            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", run);
            } else {
                run();
            }
        })();
        </script>';
}
