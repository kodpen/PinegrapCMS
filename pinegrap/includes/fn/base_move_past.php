<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a move to another base currency (base_move.php) leaves as it was:
 * what a gift card had left after a past use (applied_gift_cards.old_balance
 * and new_balance) and a commission paid out before the move. Neither row
 * names a currency, so a reader asks here which base its figure is in
 * before it prints the figure under a symbol or adds it to others.
 *
 * Only the last move is known: a figure older than the one before it is
 * read as the last move's old base.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');

/**
 * The move that made a currency the base, open or through; null when there
 * is none or the base was changed again without one. Pure.
 *
 * @param string|null $text  the record's stored text
 * @param string      $base  the base's code
 * @return array|null  pg_base_move_decode()
 */
function pg_base_move_past_of($text, $base)
{
    $move = pg_base_move_decode((string) $text);

    return (($move !== null) && ($move['new'] === pg_order_currency_code($base))) ? $move : null;
}

/**
 * pg_base_move_past_of() for this shop, read once a request.
 *
 * @return array|null
 */
function pg_base_move_past()
{
    static $move = false;

    if ($move === false) {
        $move = pg_base_move_past_of(pg_base_move_read(), defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    }

    return $move;
}

/**
 * What a card had left after an order, in today's base. Pure.
 *
 * @param int|string $left        applied_gift_cards.old_balance or new_balance
 * @param int|string $order_date  orders.order_date
 * @param array|null $move        pg_base_move_past()
 * @return int
 */
function pg_base_move_past_card_base($left, $order_date, $move)
{
    if (($move === null) || ((int) $order_date > (int) $move['at'])) {
        return (int) $left;
    }

    return pg_base_move_amount($left, $move['rate'], $move['new']);
}

/**
 * What a card had left after an order, in the order's own currency: the page
 * that prints the order prints it beside the order's amounts. Pure.
 *
 * @param int|string $left
 * @param int|string $order_date
 * @param string     $charged  orders.charged_currency
 * @param float|null $rate     pg_order_card_rate()
 * @param array|null $move
 * @return int|null  null when the order's rate is not known
 */
function pg_base_move_past_card_order($left, $order_date, $charged, $rate, $move)
{
    // The order is in the base the figure was written in.
    if (($move !== null) && ((int) $order_date <= (int) $move['at']) && (pg_order_currency_code($charged) === $move['old'])) {
        return (int) $left;
    }

    return ($rate === null) ? null : pg_order_card_from_base(pg_base_move_past_card_base($left, $order_date, $move), $rate);
}

/**
 * What a card had left after an order, as the site's order pages and mails
 * print the order's amounts; in the base currency when the order's rate is
 * not known.
 *
 * @param int        $order_id
 * @param int|string $left
 * @param string     $format  html or plain_text (prepare_price_for_output())
 * @return string
 */
function pg_base_move_past_card_text($order_id, $left, $format = 'html')
{
    static $orders = array();

    $order_id = (int) $order_id;

    if (!isset($orders[$order_id])) {
        $orders[$order_id] = (array) db_item("SELECT id, status, order_date" . pg_order_card_rate_select_sql() . " FROM orders WHERE id = '" . $order_id . "'");
    }

    $order = $orders[$order_id];
    $order_date = $order['order_date'] ?? 0;
    $amount = pg_base_move_past_card_order($left, $order_date, $order['charged_currency'] ?? '', pg_order_card_rate($order), pg_base_move_past());

    if ($amount === null) {
        return pg_order_money(array(), pg_base_move_past_card_base($left, $order_date, pg_base_move_past()));
    }

    return ($format === 'html')
        ? prepare_price_for_output($amount, false, '', 'html')
        : prepare_price_for_output($amount, false, '', 'plain_text', true, false);
}

/**
 * Whether a commission keeps its figure in the old base: paid out before the
 * move and not saved since. A referral's reward was converted though it is
 * paid (pg_base_move_balances_where()). Pure.
 *
 * @param array      $row   status, affiliate_code, created_timestamp,
 *                          last_modified_timestamp
 * @param array|null $move
 * @return bool
 */
function pg_base_move_past_commission(array $row, $move)
{
    return ($move !== null) && ((string) ($row['status'] ?? '') === 'paid')
        && (max((int) ($row['created_timestamp'] ?? 0), (int) ($row['last_modified_timestamp'] ?? 0)) <= (int) $move['at'])
        && !pg_referral_code_shaped((string) ($row['affiliate_code'] ?? ''));
}

/**
 * A commission's amount in today's base. Pure.
 *
 * @param array      $row   amount and what pg_base_move_past_commission() reads
 * @param array|null $move
 * @return int
 */
function pg_base_move_past_commission_base(array $row, $move)
{
    return pg_base_move_past_commission($row, $move) ? pg_base_move_amount($row['amount'], $move['rate'], $move['new']) : (int) $row['amount'];
}

/**
 * A commission's amount as a screen prints it: one paid out before a move in
 * the currency it was paid in. Plain text the caller escapes.
 *
 * @param array $row
 * @return string
 */
function pg_base_move_past_commission_text(array $row)
{
    $move = pg_base_move_past();

    return pg_order_money(pg_base_move_past_commission($row, $move) ? array('charged_currency' => $move['old']) : array(), (int) ($row['amount'] ?? 0));
}

/**
 * pg_base_move_past_commission_base() in a query over commissions. Pure.
 *
 * @param array|null $move
 * @return string  SQL
 */
function pg_base_move_past_commission_sql($move)
{
    if ($move === null) {
        return 'commissions.amount';
    }

    $step = pg_currency_minor_step($move['new']);
    $rate = pg_store_currency_rate_text($move['rate']);
    $amount = ($step > 1)
        ? 'ROUND(commissions.amount * ' . $rate . ' / ' . $step . ') * ' . $step
        : 'ROUND(commissions.amount * ' . $rate . ')';

    return "(CASE WHEN commissions.amount > 0 AND commissions.status = 'paid' AND commissions.created_timestamp <= " . (int) $move['at'] . "
            AND commissions.last_modified_timestamp <= " . (int) $move['at'] . "
            AND " . pg_referral_row_sql('commissions.affiliate_code', false) . "
        THEN GREATEST(" . $step . ", " . $amount . ") ELSE commissions.amount END)";
}
