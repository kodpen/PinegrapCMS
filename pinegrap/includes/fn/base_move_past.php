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
 * The record of the last move keeps the moves before it ('earlier', oldest
 * first; one made before the record did so is not known). A commission is
 * read through every move since it was paid. A card's past use is read by the
 * last move alone: one older than the move before it is read as the last
 * move's old base.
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
 * What the record of the next move keeps of the moves before it. A base
 * changed without a move since the last one ends the list: nothing says what
 * the older figures are worth in it. Pure.
 *
 * @param array|null $last  the record now, pg_base_move_decode()
 * @param string     $base  the base the next move leaves
 * @return array  oldest first: old, new, rate, at, done, finished
 */
function pg_base_move_past_kept($last, $base)
{
    if (($last === null) || ($last['new'] !== pg_order_currency_code($base))) {
        return array();
    }

    return array_merge(
        (array) ($last['earlier'] ?? array()),
        array(array_intersect_key($last, array('old' => 1, 'new' => 1, 'rate' => 1, 'at' => 1, 'done' => 1, 'finished' => 1)))
    );
}

/**
 * The record as it stood before a move was opened. Pure.
 *
 * @param array $move
 * @return array|null  null when none was kept
 */
function pg_base_move_past_before(array $move)
{
    $earlier = (array) ($move['earlier'] ?? array());
    $last = array_pop($earlier);

    if ($last === null) {
        return null;
    }

    return pg_base_move_decode(pg_base_move_encode((($earlier === array()) ? array() : array('earlier' => $earlier)) + $last));
}

/**
 * The move that made a currency the base, open or through; null when there
 * is none or the base was changed again without one. While the next move is
 * open and the base is still the one it leaves, the move before it. Pure.
 *
 * @param string|null $text  the record's stored text
 * @param string      $base  the base's code
 * @return array|null  pg_base_move_decode()
 */
function pg_base_move_past_of($text, $base)
{
    $base = pg_order_currency_code($base);
    $move = pg_base_move_decode((string) $text);

    if (pg_base_move_is_open($move) && ($move['old'] === $base)) {
        $move = pg_base_move_past_before($move);
    }

    return (($move !== null) && ($move['new'] === $base)) ? $move : null;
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
 * pg_base_move_past_of() as the database stands now, for a save that writes
 * an amount by it and may have begun before a move.
 *
 * @return array|null|false  false while a move is opened and its base not
 *                           written yet, or when the read failed: nothing
 *                           says then which base a figure is in
 */
function pg_base_move_past_now()
{
    $text = pg_base_move_read();

    if ($text === null) {
        return false;
    }

    $move = pg_base_move_decode($text);

    if ($move === null) {
        return null;
    }

    $base = (string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1");

    if (pg_base_move_is_open($move) && (pg_base_move_ready($move, $base, time()) !== 'work')) {
        return false;
    }

    return pg_base_move_past_of($text, $base);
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
 * The moves a commission's figure has not been through: those since it was
 * paid out, by the time of its last save. The save that sets it back
 * converts it and writes a later time, so it is never converted again. A
 * referral's reward was converted though it is paid
 * (pg_base_move_balances_where()). Pure.
 *
 * @param array      $row   status, affiliate_code, created_timestamp,
 *                          last_modified_timestamp
 * @param array|null $move  pg_base_move_past()
 * @return array  oldest first: the figure is in the old base of the first
 */
function pg_base_move_past_commission_moves(array $row, $move)
{
    if (($move === null) || ((string) ($row['status'] ?? '') !== 'paid') || pg_referral_code_shaped((string) ($row['affiliate_code'] ?? ''))) {
        return array();
    }

    $paid = max((int) ($row['created_timestamp'] ?? 0), (int) ($row['last_modified_timestamp'] ?? 0));

    return array_values(array_filter(pg_base_move_past_all($move), function ($one) use ($paid) {
        return $paid <= (int) $one['at'];
    }));
}

/**
 * A move and the ones before it, oldest first. Pure.
 *
 * @param array $move
 * @return array
 */
function pg_base_move_past_all(array $move)
{
    return array_merge((array) ($move['earlier'] ?? array()), array($move));
}

/**
 * Whether a commission keeps its figure in an old base: paid out before a
 * move and not saved since. Pure.
 *
 * @param array      $row   pg_base_move_past_commission_moves()
 * @param array|null $move
 * @return bool
 */
function pg_base_move_past_commission(array $row, $move)
{
    return pg_base_move_past_commission_moves($row, $move) !== array();
}

/**
 * A commission's amount in today's base: through each move since it was
 * paid, in their order. Pure.
 *
 * @param array      $row   amount and what pg_base_move_past_commission() reads
 * @param array|null $move
 * @return int
 */
function pg_base_move_past_commission_base(array $row, $move)
{
    $amount = (int) $row['amount'];

    foreach (pg_base_move_past_commission_moves($row, $move) as $one) {
        $amount = pg_base_move_amount($amount, $one['rate'], $one['new']);
    }

    return $amount;
}

/**
 * The Site Log line of a commission set back after a move, both figures with
 * their codes. Pure but for pg_log_lang().
 *
 * @param array $row   reference_code, amount and what
 *                     pg_base_move_past_commission() reads, before the save
 * @param array $move
 * @return string
 */
function pg_base_move_past_commission_log(array $row, array $move)
{
    $money = function ($minor, $code) {
        return number_format($minor / 100, pg_money_decimals($minor, $code), '.', '') . ' ' . $code;
    };
    $moves = pg_base_move_past_commission_moves($row, $move);

    return pg_log_lang(array(
        'string' => 'Commission ({var:1}) was paid before the shop moved to another base currency. It is not Paid any more, so its amount was converted from {var:2} to {var:3}.',
        'vars' => array((string) $row['reference_code'], $money((int) $row['amount'], $moves[0]['old']), $money(pg_base_move_past_commission_base($row, $move), $move['new'])),
    ));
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
    $moves = pg_base_move_past_commission_moves($row, pg_base_move_past());

    return pg_order_money(($moves !== array()) ? array('charged_currency' => $moves[0]['old']) : array(), (int) ($row['amount'] ?? 0));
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

    $moves = pg_base_move_past_all($move);
    $cases = '';

    foreach ($moves as $index => $first) {
        $amount = 'commissions.amount';

        foreach (array_slice($moves, $index) as $one) {
            $step = pg_currency_minor_step($one['new']);
            $rate = pg_store_currency_rate_text($one['rate']);
            $amount = 'GREATEST(' . $step . ', ' . (($step > 1)
                ? 'ROUND(' . $amount . ' * ' . $rate . ' / ' . $step . ') * ' . $step
                : 'ROUND(' . $amount . ' * ' . $rate . ')') . ')';
        }

        $cases .= "
        WHEN commissions.amount > 0 AND commissions.status = 'paid' AND commissions.created_timestamp <= " . (int) $first['at'] . "
            AND commissions.last_modified_timestamp <= " . (int) $first['at'] . "
            AND " . pg_referral_row_sql('commissions.affiliate_code', false) . "
        THEN " . $amount;
    }

    return '(CASE' . $cases . ' ELSE commissions.amount END)';
}
