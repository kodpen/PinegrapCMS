<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a cancelled order's money is made of beside its payment: the part
 * gift cards paid, the part store credit paid, what the customer paid
 * afterwards in their place and what was given back before the cancellation.
 *
 * A cancellation puts nothing back on a card by itself
 * (process_order_cancellation()): the operator returns the amounts, or gives
 * what the order still owes as store credit. pg_order_cancel_parts() works
 * the parts out; the order screen's cancel box, the notices after a cancel
 * and the cancellation e-mail all read it, so they name the same figures.
 * The customer's cancel form takes its card sentence from here too.
 * Every amount is in the order's own currency.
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
 * The parts of what an order owes its customer once it is cancelled, in
 * minor units of the order's currency. The cards are counted up to what is
 * still owed, the last ones trimmed first, as the site log line names them
 * (pg_order_gift_card_refund_line()). Pure.
 *
 * @param array  $owed     pg_order_cancel_refund_owed(): payment, gift_card
 * @param array  $cards    the order's applied cards in the order they were
 *                         applied: amount, givex, and of the gift_cards row
 *                         card_id (null when deleted), user_id,
 *                         expiration_date, expires_at
 * @param int    $refunded orders.refunded_amount, the payment money given back
 * @param string $today    Y-m-d
 * @param int    $now      unix time
 * @param int    $rest     what the customer paid afterwards for the part the
 *                         cards left short (pg_order_gift_card_rest()); what
 *                         went back came off it first
 * @return array 'payment'      payment money left,
 *               'refunded'     given back before, payment and card money,
 *               'gift_card'    owed for gift cards,
 *               'store_credit' owed for the customer's store credit,
 *               'cards'        both,
 *               'closed'       of it, on cards that expired or were deleted,
 *               'provider'     of it, on cards of an outside provider,
 *               'rest'         owed of what was paid in the cards' place
 */
function pg_order_cancel_parts(array $owed, array $cards, $refunded, $today, $now, $rest = 0)
{
    $left = max(0, (int) ($owed['gift_card'] ?? 0));
    $gave = 0;
    $parts = array('payment' => max(0, (int) ($owed['payment'] ?? 0)), 'refunded' => 0, 'gift_card' => 0, 'store_credit' => 0, 'cards' => 0, 'closed' => 0, 'provider' => 0, 'rest' => 0);

    foreach ($cards as $card) {
        $amount = max(0, (int) round((float) $card['amount']));
        $gave += $amount;
        $amount = min($amount, $left);

        if ($amount <= 0) {
            continue;
        }

        $left -= $amount;
        $parts['cards'] += $amount;
        $parts[((int) ($card['user_id'] ?? 0) > 0) ? 'store_credit' : 'gift_card'] += $amount;

        if (!empty($card['givex'])) {
            $parts['provider'] += $amount;
            continue;
        }

        $last_day = (string) ($card['expiration_date'] ?? '');
        $ends = (int) ($card['expires_at'] ?? 0);

        if (((int) ($card['card_id'] ?? 0) <= 0)
            || (($last_day !== '') && ($last_day !== '0000-00-00') && ($last_day < (string) $today))
            || (($ends > 0) && ($ends <= (int) $now))) {
            $parts['closed'] += $amount;
        }
    }

    $parts['rest'] = min($left, max(0, (int) $rest));
    $parts['refunded'] = max(0, (int) round((float) $refunded)) + ($gave - $parts['cards']) + (max(0, (int) $rest) - $parts['rest']);

    return $parts;
}

/**
 * pg_order_cancel_parts() of one order, its cards read from the database.
 *
 * @param array $order an orders row: id, total, payment_method,
 *                     transaction_id, refunded_amount, paid_at
 * @return array
 */
function pg_order_cancel_parts_of(array $order)
{
    // A row without the column says null, which is "not known", not unpaid.
    if (array_key_exists('paid_at', $order) && ($order['paid_at'] === null)) {
        unset($order['paid_at']);
    }

    $credit = pg_credit_ready();
    $cards = db_items(
        "SELECT applied_gift_cards.amount, applied_gift_cards.givex, gift_cards.id AS card_id, gift_cards.expiration_date,
            " . ($credit ? 'gift_cards.user_id, gift_cards.expires_at' : '0 AS user_id, 0 AS expires_at') . "
         FROM applied_gift_cards
         LEFT JOIN gift_cards ON gift_cards.id = applied_gift_cards.gift_card_id
         WHERE applied_gift_cards.order_id = '" . (int) ($order['id'] ?? 0) . "'
         ORDER BY applied_gift_cards.id");

    return pg_order_cancel_parts(pg_order_cancel_refund_owed($order), is_array($cards) ? $cards : array(), $order['refunded_amount'] ?? 0, date('Y-m-d'), time(),
        pg_order_gift_card_rest((int) ($order['id'] ?? 0)));
}

/**
 * What the operator is told of the card parts, a lang() argument a line and
 * none when no card paid: $before in the cancel box, else once the order is
 * cancelled. Pure.
 *
 * @param array    $parts  pg_order_cancel_parts()
 * @param callable $money  minor units => the amount as HTML
 * @param bool     $before
 * @return array
 */
function pg_order_cancel_parts_lines(array $parts, $money, $before)
{
    $lines = array();

    if ($parts['gift_card'] > 0) {
        $lines[] = array(
            'string' => $before
                ? '{var:1} paid by gift card will NOT be returned automatically. Return it to the cards after the cancellation; the site log will name them.'
                : '{var:1} paid by gift card was NOT returned automatically. Return it to the cards; the site log names them.',
            'vars'   => array($money($parts['gift_card'])));
    }

    if ($parts['store_credit'] > 0) {
        $lines[] = array(
            'string' => $before
                ? '{var:1} paid by store credit will NOT be returned automatically. Return it to the customer\'s store credit after the cancellation; the site log will name the cards.'
                : '{var:1} paid by store credit was NOT returned automatically. Return it to the customer\'s store credit; the site log names the cards.',
            'vars'   => array($money($parts['store_credit'])));
    }

    if ($parts['closed'] > 0) {
        $lines[] = array(
            'string' => 'Of this, {var:1} was paid by cards that have expired or were deleted: give an expired card a later expiration date first, and the customer a new card for a deleted one.',
            'vars'   => array($money($parts['closed'])));
    }

    if ($parts['provider'] > 0) {
        $lines[] = array(
            'string' => 'Of this, {var:1} was paid by Givex cards: return it at the provider.',
            'vars'   => array($money($parts['provider'])));
    }

    if (($parts['rest'] ?? 0) > 0) {
        $lines[] = array(
            'string' => $before
                ? '{var:1} the customer paid for the part the gift cards did not cover will NOT be returned automatically. Give it back by hand or as store credit after the cancellation.'
                : '{var:1} the customer paid for the part the gift cards did not cover was NOT returned automatically. Give it back by hand or as store credit.',
            'vars'   => array($money($parts['rest'])));
    }

    return $lines;
}

/**
 * What the customer is told of the gift card and store credit money a cancel
 * leaves for staff to give back: the order page before the cancel and the
 * e-mail after it say the same. Pure but for the translation.
 *
 * @param array $parts pg_order_cancel_parts()
 * @return string plain text, '' when the order owes neither
 */
function pg_order_cancel_cards_text(array $parts)
{
    if (($parts['rest'] ?? 0) > 0) {
        return lang('What was paid by gift card or store credit, and what you paid for the part they did not cover, is returned separately, by hand. Please contact us about it.');
    }

    return ($parts['cards'] > 0)
        ? lang('What was paid by gift card or store credit is returned separately, by hand. Please contact us about it.')
        : '';
}

/**
 * The rows of the cancellation e-mail: what was given back before, and what
 * gift cards and store credit paid that is still to go back. '' when there
 * is neither. Pure but for the translation.
 *
 * @param array    $parts pg_order_cancel_parts()
 * @param callable $money minor units => the amount as plain text
 * @return string HTML
 */
function pg_order_cancel_parts_mail_html(array $parts, $money)
{
    $html = '';
    $rows = array(
        array(lang('Refunded before the cancellation'), $parts['refunded']),
        array(lang('Gift card part still to be returned'), $parts['gift_card']),
        array(lang('Store credit part still to be returned'), $parts['store_credit']),
        array(lang('Paid for the part the gift cards did not cover, still to be returned'), $parts['rest'] ?? 0),
    );

    foreach ($rows as $row) {
        if ($row[1] > 0) {
            $html .= '<p style="margin:0 0 12px;"><strong>' . h($row[0]) . ':</strong> ' . h($money($row[1])) . '</p>';
        }
    }

    $cards = pg_order_cancel_cards_text($parts);

    if ($cards !== '') {
        $html .= '<p style="margin:0 0 12px;">' . h($cards) . '</p>';
    }

    return $html;
}
