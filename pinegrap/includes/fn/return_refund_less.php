<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A return that gave back less money than its goods are worth, or more: what
 * the return invoice screen says of it and opens with, and the rest it can
 * still give.
 *
 * Loaded by its callers.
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
 * The warning for a refund smaller than the return's worth. The return
 * invoice opens with the whole pieces, so issued as it stands it credits the
 * full price and the order then asks for the difference to be paid out. Pure.
 *
 * @param int      $amount what was refunded, minor units; 0 when the money
 *                         went back another way
 * @param int      $worth  what the return was still worth before the refund
 * @param callable $money  minor units to text
 * @param bool     $parts  kept parts of a set came back: they stand beside
 *                         the lines and have no quantity to lower
 * @return string '' when the refund covers the goods
 */
function pg_return_refund_less_text($amount, $worth, callable $money, $parts = false)
{
    $amount = (int) $amount;
    $worth = (int) $worth;

    if (($amount <= 0) || ($amount >= $worth)) {
        return '';
    }

    return lang(array(
        'string' => $parts ? '{var:1} was refunded, but the goods are worth {var:2}. The return invoice credits the parts that come back in full, leaving the store owing the customer {var:3}. Refund that on the order as well, or leave the return invoice unissued until the amount is settled.'
            : '{var:1} was refunded, but the goods are worth {var:2}. Issued with whole pieces, the return invoice leaves the store owing the customer {var:3}. To credit only what was refunded, lower the quantity: 0.5 is half of one piece.',
        'vars'   => array($money($amount), $money($worth), $money($worth - $amount)),
    ));
}

/**
 * What a return was still worth to its customer before its refund: what the
 * return invoice credits, as far as the order holds that much. The card's
 * suggested amount is less where a payment service gives back its own part
 * alone and a gift card paid the rest, which stays owed. Pure.
 *
 * @param array $plan pg_return_refund_plan()
 * @return int minor units
 */
function pg_return_refund_less_worth(array $plan)
{
    return max(0, min((int) ($plan['rest'] ?? 0), (int) ($plan['credit_remaining'] ?? 0)));
}

/**
 * The pieces a refunded return's invoice opens with when more was given back
 * than the goods come to: a charge of the order (its shipping, its surcharge)
 * joins them where the refund comes to just that much more. Any other amount
 * names no line and leaves the goods alone. Pure.
 *
 * @param array|null $source     erp_order_refund_lines()
 * @param array      $quantities invoice line id => quantity of the goods
 * @param int        $amount     what was refunded, minor units
 * @return array $quantities, with the charges given back whole
 */
function pg_return_refund_more_quantities($source, array $quantities, $amount)
{
    if (!is_array($source) || (($source['source'] ?? '') !== 'invoice')
        || ((int) $amount <= (int) erp_order_refund_rest($source, $quantities)['amount'])) {
        return $quantities;
    }

    $tried = array($quantities);

    foreach ($source['lines'] as $line) {
        if (((int) $line['product_id'] !== 0) || ((int) $line['line_total'] <= 0) || ((float) $line['remaining_qty'] <= 0.00001)
            || isset($quantities[(int) $line['id']])) {
            continue;
        }

        // Each charge alone, then beside the ones before it. Few lines are a
        // charge; an invoice written by hand may hold more.
        foreach (array_slice($tried, 0, 8) as $before) {
            $with = $before + array((int) $line['id'] => (float) $line['remaining_qty']);
            $come_to = erp_order_refund_rest($source, $with);

            if (($come_to['error'] === '') && ((int) $come_to['amount'] === (int) $amount)) {
                return $with;
            }

            $tried[] = $with;
        }
    }

    return $quantities;
}

/**
 * What a refunded return can still give back: the rest of what its goods are
 * worth, at most what is left on the order.
 *
 * @param array $return a row of order_returns whose refund gave money
 * @return int minor units; 0 for an order that is not open to a refund, and
 *             while a refund of the return that came back waits to be sent
 *             again, and where the rest goes back by hand
 *             (pg_return_rest_by_hand_text())
 */
function pg_return_rest_left(array $return)
{
    $loaded = isset($return['items']) ? $return : pg_return_load((int) $return['id']);
    $plan = $loaded ? pg_return_refund_plan($loaded) : null;

    if (($plan === null) || !pg_return_refund_order_open($plan['order']['status']) || pg_return_rest_by_hand($plan)
        || (pg_return_refund_less_worth($plan) <= 0)) {
        return 0;
    }

    return pg_return_rest_waits($loaded) ? 0 : pg_return_refund_less_worth($plan);
}

/**
 * Whether a refund of the return came back and waits to be sent again.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_rest_waits(array $return)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

    return pg_refund_attempt_to_send_again((array) db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'"), (int) $return['id']) !== null;
}

/**
 * Whether the rest of a return is left to a person: its order's ERP card holds
 * money paid back beyond the refunds the order counts, and no refund of the
 * order writes a payment of its own (pg_order_auto_receipt_follows()).
 *
 * @param array $plan pg_return_refund_plan()
 * @return bool
 */
function pg_return_rest_by_hand(array $plan)
{
    return ((int) ($plan['paid_back'] ?? 0) > 0)
        && !pg_order_auto_receipt_follows((array) db_item("SELECT * FROM orders WHERE id = '" . (int) $plan['order']['id'] . "'"));
}

/**
 * Why a return with a rest gives none of it: its order's ERP card holds money
 * paid back by a person, and the payments of this order are recorded by hand,
 * those of its refunds as well (pg_return_rest_by_hand()), or that money was
 * all that was left. A payment that only records a refund closes nothing. The till's own
 * payment for a refund that came back is not by hand: it waits to be sent again.
 *
 * @param array $return a row of order_returns
 * @return string plain text, '' for any other return
 */
function pg_return_rest_by_hand_text(array $return)
{
    if (((int) ($return['refunded_at'] ?? 0) <= 0) || ((int) ($return['refund_amount'] ?? 0) <= 0) || !empty($return['refund_unclear'])) {
        return '';
    }

    $loaded = isset($return['items']) ? $return : pg_return_load((int) $return['id']);
    $plan = $loaded ? pg_return_refund_plan($loaded) : null;

    if (((int) ($plan['paid_back'] ?? 0) <= 0) || ((int) $plan['rest'] <= 0) || !pg_return_refund_order_open($plan['order']['status']) || pg_return_rest_waits($loaded)) {
        return '';
    }

    if (!pg_return_rest_by_hand($plan)) {
        return (pg_return_refund_less_worth($plan) > 0) ? '' : pg_return_rest_paid_back_text($plan) . ' ' . lang('There is nothing left to refund on this order.');
    }

    return lang(array(
        'string' => '{var:1} of this order was paid back by hand from its ERP card, so no more money is given back with this return here. If the customer is still owed a part, pay it back from the ERP card too.',
        'vars'   => array(pg_return_money_text((int) $plan['paid_back'], $plan['order']))));
}

/**
 * The rest of a return, none where it is only rounding: the same pieces come
 * to another cent of price and of tax once others of their line went back.
 * Pure.
 *
 * @param int $rest  minor units
 * @param int $lines how many lines the return has
 * @param int $step  the currency's smallest unit in hundredths
 * @return int
 */
function pg_return_rest_counted($rest, $lines, $step = 1)
{
    return ((int) $rest > 2 * max(1, (int) $lines) * max(1, (int) $step)) ? (int) $rest : 0;
}

/**
 * Why an amount is more than a return can still give: what paid its exchange
 * order, or went back with it already, is not given twice. The one check of
 * the return's screen, the API and an assistant's card. Pure.
 *
 * @param array  $plan   pg_return_refund_plan()
 * @param int    $amount minor units
 * @param string $method driver, credit or manual
 * @return string plain text, '' when it can be given
 */
function pg_return_rest_refusal(array $plan, $amount, $method = 'manual')
{
    if (!empty($plan['second']) && ((int) $amount <= 0)) {
        return lang('The refund amount must be greater than 0.');
    }

    $most = !empty($plan['second']) ? pg_return_refund_less_worth($plan) : (int) ($plan['rest'] ?? 0);

    if ((((int) ($plan['exchanged'] ?? 0) <= 0) && ((int) ($plan['given'] ?? 0) <= 0)) || ((int) $amount <= $most)) {
        return ($method === 'credit') ? pg_return_credit_refusal($plan, $amount) : pg_return_service_refusal($plan, $amount, $method);
    }

    return trim(pg_return_rest_paid_back_text($plan) . ' ' . lang(array(
        'string' => 'This return paid an exchange order or was refunded in part already: at most {var:1} can be given back.',
        'vars'   => array(pg_return_money_text($most, $plan['order'])))));
}

/**
 * Why an amount cannot go out through the payment service with a return's
 * first refund: the order's ERP card paid money back by hand, and less than
 * that is left. Nothing on the order says whether such a payment is this
 * refund's own record, so the sentence names both ways on. Pure.
 *
 * @param array  $plan   pg_return_refund_plan()
 * @param int    $amount minor units
 * @param string $method driver, credit or manual
 * @return string plain text, '' when it can be given, or is refused elsewhere
 */
function pg_return_service_refusal(array $plan, $amount, $method)
{
    if (($method !== 'driver') || !empty($plan['second']) || ((int) ($plan['paid_by_hand'] ?? 0) <= 0) || ((int) $amount <= (int) $plan['service_left'])) {
        return '';
    }

    return pg_return_service_warning($plan, true) . ' ' . lang('If it was recorded by mistake, cancel that payment first.');
}

/**
 * What a person reads before a refund through the payment service on an order
 * whose ERP card paid money back by hand: the sum, and that the refund would
 * go out twice if that payment is its record. The sum alone, as the till, the
 * account and the document are the ERP's. Pure.
 *
 * @param array $plan pg_return_refund_plan()
 * @param bool  $most name what the service can still give too
 * @return string plain text, '' where nothing was paid back by hand, or the
 *                refund cannot go through a service
 */
function pg_return_service_warning(array $plan, $most = false)
{
    if (((string) ($plan['driver'] ?? '') === '') || ((int) ($plan['paid_by_hand'] ?? 0) <= 0)) {
        return '';
    }

    $vars = array(pg_return_money_text((int) $plan['paid_by_hand'], $plan['order']), pg_return_money_text((int) $plan['service_left'], $plan['order']));

    if ((int) $plan['service_left'] <= 0) {
        $text = lang(array('string' => '{var:1} of this order was paid back by hand, so nothing is left to give back through the payment service.', 'vars' => $vars));
    } elseif ($most) {
        $text = lang(array('string' => '{var:1} of this order was paid back by hand, so the payment service can give back at most {var:2}.', 'vars' => $vars));
    } else {
        $text = lang(array('string' => '{var:1} of this order was paid back by hand.', 'vars' => $vars));
    }

    return $text . ' ' . lang('If that payment is the record of this refund, do not refund through the payment service: record the refund as made another way.');
}

/**
 * The most a return's refund can give as store credit: the payment money left
 * once what the order's ERP card paid back is taken off, and the gift card
 * part still owed. Pure.
 *
 * @param array $plan pg_return_refund_plan()
 * @return int minor units
 */
function pg_return_credit_most(array $plan)
{
    return max(0, (int) ($plan['credit_left'] ?? $plan['remaining'] ?? 0)) + max(0, (int) ($plan['gift_card_owed'] ?? 0));
}

/**
 * The most a return can give as store credit, in words. Pure but for lang().
 *
 * @param array $plan pg_return_refund_plan()
 * @return string plain text
 */
function pg_return_credit_most_text(array $plan)
{
    $most = pg_return_credit_most($plan);

    return ($most > 0)
        ? lang(array('string' => 'At most {var:1} can be given as store credit.', 'vars' => array(pg_return_money_text($most, $plan['order']))))
        : lang('Nothing is left to give as store credit.');
}

/**
 * Why an amount cannot be given as store credit with a return's first refund:
 * the order's ERP card paid money back, and less than that is left. A payment
 * by hand is never the record of a credit, so nothing is asked about it. Pure
 * but for lang().
 *
 * @param array $plan   pg_return_refund_plan()
 * @param int   $amount minor units
 * @return string plain text, '' when it can be given, or is refused elsewhere
 */
function pg_return_credit_refusal(array $plan, $amount)
{
    if (!empty($plan['second']) || ((int) ($plan['credit_by_hand'] ?? 0) <= 0) || ((int) $amount <= pg_return_credit_most($plan))) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');

    return pg_order_erp_paid_back_text((int) $plan['credit_by_hand'], pg_return_money_text((int) $plan['credit_by_hand'], $plan['order']))
        . ' ' . pg_return_credit_most_text($plan) . ' ' . lang('If it was recorded by mistake, cancel that payment first.');
}

/**
 * A return's plan as one way to give the money back reads it: for the payment
 * service and for store credit, what is left is what each can still give
 * (service_left, credit_left). Pure.
 *
 * @param array  $plan   pg_return_refund_plan()
 * @param string $method driver, credit or manual
 * @return array the plan
 */
function pg_return_refund_plan_for(array $plan, $method)
{
    $left = array('driver' => 'service_left', 'credit' => 'credit_left')[(string) $method] ?? '';

    if (($left !== '') && isset($plan[$left])) {
        $plan['remaining'] = (int) $plan[$left];
        $plan['credit_remaining'] = $plan['remaining'] + (int) ($plan['gift_card_owed'] ?? 0);
    }

    return $plan;
}

/**
 * What the order's ERP card paid back, for the rest of a return: it is not on
 * the order any more.
 *
 * @param array $plan pg_return_refund_plan()
 * @return string plain text, '' when it takes nothing off
 */
function pg_return_rest_paid_back_text(array $plan)
{
    if (empty($plan['second']) || ((int) ($plan['paid_back'] ?? 0) <= 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');

    return pg_order_erp_paid_back_text((int) $plan['paid_back'], pg_return_money_text((int) $plan['paid_back'], $plan['order']));
}

/**
 * What the payment service still owes of a return's refund: what it was asked
 * for less what it gave, less the refunds since that may have given the rest,
 * those by an amount on the order's screen too. A smaller amount that staff
 * asked for is none.
 *
 * @param array $return a row of order_returns
 * @param array $plan   pg_return_refund_plan()
 * @return array|null given, asked, owed (minor units)
 */
function pg_return_fell_short(array $return, array $plan)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

    // By the refund's row: sent again after it came back, it has another
    // attempt and the same row.
    $attempt = pg_refund_attempts_ready() ? db_item("SELECT order_refund_attempts.details, order_refund_attempts.order_refund_id, order_refunds.amount_cents AS amount
        FROM order_refund_attempts
        INNER JOIN order_refunds ON (order_refunds.id = order_refund_attempts.order_refund_id) AND (order_refunds.amount_cents > 0)
        WHERE (order_refund_attempts.return_id = '" . (int) $return['id'] . "') AND (order_refund_attempts.details LIKE '%\"asked\":%')
            AND (order_refund_attempts.status NOT IN ('asked', 'unclear'))
        ORDER BY order_refund_attempts.id DESC LIMIT 1") : null;
    $asked = (is_array($attempt) && $attempt) ? pg_refund_attempt_details($attempt)['asked'] : 0;

    if ($asked <= (int) ($attempt['amount'] ?? 0)) {
        return null;
    }

    $since = (int) db_value("SELECT COALESCE(SUM(amount_cents), 0) FROM order_refunds
        WHERE (order_id = '" . (int) $return['order_id'] . "') AND (id > '" . (int) $attempt['order_refund_id'] . "')
            AND ((notes = 'Return request #" . (int) $return['id'] . "') OR ((refund_type = 'refund') AND (COALESCE(notes, '') NOT LIKE '%lines%')))");
    $owed = min($asked - (int) $attempt['amount'] - $since, pg_return_refund_less_worth($plan));

    return ($owed > 0) ? array('given' => (int) $attempt['amount'], 'asked' => $asked, 'owed' => $owed) : null;
}
