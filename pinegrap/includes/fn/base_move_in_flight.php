<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order that completes while or after the shop moves to another base
 * currency (base_move.php), whose amounts were written before: it keeps the
 * old base's code and the move's rate from its completion on. The job cannot
 * give them, as the order is placed later than the move.
 *
 * What the amounts are in is read from what the completing request itself
 * holds, never guessed from a date:
 * - A request that began before the new base was saved still has the old
 *   base's code (BASE_CURRENCY_CODE is read once a request), and priced the
 *   order in it.
 * - A payment was asked in one currency. The payment service names it in its
 *   message, and pg_payment_call() keeps it in the state the visitor's
 *   return reads. A payment for the order's whole total says what the total
 *   is in, whichever base the shop has by then.
 * - A market's order in a third currency has a rate to the base. The checkout
 *   notes the base it sealed the rate against and the rate itself
 *   (pg_market_cart_seal()): the rate is turned into one to the new base only
 *   while the order still has exactly the one sealed against the old.
 *
 * An open cart is priced again when it is read. The visitor's session notes
 * the base the cart was last priced in as a whole; one priced in the old base
 * is priced again before a payment is asked for it, and confirmed again
 * (pg_base_move_cart_confirm()).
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

/**
 * The currency columns of an order completed by a request that began before
 * the new base was saved, array() when they stay as they are. A move that is
 * through counts only when it ended after the request began: its record
 * stays, and says nothing of a base set back by hand later. Pure.
 *
 * @param string     $charged  orders.charged_currency
 * @param string     $base     the base's code as the request read it
 * @param array|null $move     pg_base_move_decode()
 * @param int        $began    when the request began
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_request_values($charged, $base, $move, $began)
{
    if (!is_array($move) || (pg_order_currency_code($charged) !== '') || (pg_order_currency_code($base) !== $move['old'])
        || (!pg_base_move_is_open($move) && ((int) $move['finished'] < (int) $began))) {
        return array();
    }

    return array('charged_currency' => $move['old'], 'charged_rate' => $move['rate']);
}

/**
 * The currency columns of an order whose payment was asked in $asked, in a
 * request of the new base, array() when they stay as they are. An order
 * without a currency whose payment was asked in the old base was priced in
 * it. A cart the job took for one paying in the old base, but whose payment
 * was asked in the new one (started between the save and the job), is in the
 * new. Pure.
 *
 * @param string     $charged  orders.charged_currency
 * @param string     $asked    the payment's currency
 * @param string     $base     the base's code as the request read it
 * @param array|null $move     pg_base_move_decode()
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_asked_values($charged, $asked, $base, $move)
{
    $charged = pg_order_currency_code($charged);
    $asked = pg_order_currency_code($asked);

    if (!is_array($move) || (pg_order_currency_code($base) !== $move['new'])) {
        return array();
    }

    if (($charged === '') && ($asked === $move['old'])) {
        return array('charged_currency' => $move['old'], 'charged_rate' => $move['rate']);
    }

    if (($charged === $move['old']) && ($asked === $move['new'])) {
        return array('charged_currency' => $move['new'], 'charged_rate' => '1.00000000');
    }

    return array();
}

/**
 * pg_base_move_asked_values() of a payment a service's message reports for
 * an order still incomplete: only of the order's own payment, taken for its
 * whole total (pg_payment_notify_matches_order()). Pure.
 *
 * @param array      $answer  pg_payment_answer() of notify(), its currency in raw.currency
 * @param array|null $order   pg_payment_notify_order()
 * @param string     $base    the base's code as the request read it
 * @param array|null $move    pg_base_move_decode()
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_message_values(array $answer, $order, $base, $move)
{
    $asked = pg_base_move_message_currency($answer, $order);

    if (($asked === '') || !pg_payment_notify_matches_order($answer, $order, $asked)) {
        return array();
    }

    return pg_base_move_asked_values($order['charged_currency'] ?? '', $asked, $base, $move);
}

/**
 * The currency a message names for a payment taken for an order still
 * incomplete, '' for any other message. Pure.
 *
 * @param array      $answer
 * @param array|null $order
 * @return string
 */
function pg_base_move_message_currency(array $answer, $order)
{
    if (empty($answer['success']) || !in_array($answer['status'] ?? '', array('paid', 'authorized'), true)
        || !is_array($order) || ((string) ($order['status'] ?? '') !== 'incomplete')) {
        return '';
    }

    return pg_order_currency_code($answer['raw']['currency'] ?? '');
}

/**
 * The currency an order's payment is asked in now: its own, else the base's.
 *
 * @param array $order
 * @return string
 */
function pg_base_move_order_currency(array $order)
{
    return pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
}

/**
 * The move's record as it is stored now, null when there is none or the
 * orders cannot name a currency.
 *
 * @return array|null
 */
function pg_base_move_now()
{
    return pg_order_charged_ready() ? pg_base_move_decode((string) pg_base_move_read()) : null;
}

/**
 * The base a cart's rate was surely sealed against, '' when it cannot be
 * told: the save of a new base may fall between the read of the rate and the
 * seal. Pure.
 *
 * @param string       $base    the base's code as the request read it
 * @param string|null  $stored  the base's code in the database at the seal
 * @param float|string $used    the exchange rate the lines were priced at
 * @param float|string $now     the exchange rate in the database at the seal
 * @return string
 */
function pg_base_move_sealed_base($base, $stored, $used, $now)
{
    $base = pg_order_currency_code($base);

    return (($base === pg_order_currency_code($stored)) && ((float) $used === (float) $now)) ? $base : '';
}

/**
 * The seal's note added to what the order keeps for a payment service's
 * message (orders.legal_acceptance), which has no visitor's session. As it is
 * without a note. Pure.
 *
 * @param string|null $json
 * @param array|null  $note  order_id, base, rate (pg_market_cart_seal())
 * @param int         $order_id
 * @return string|null
 */
function pg_base_move_sealed_json($json, $note, $order_id)
{
    $data = is_string($json) ? json_decode($json, true) : null;

    if (!is_array($data) || !is_array($note) || ((int) ($note['order_id'] ?? 0) !== (int) $order_id)) {
        return $json;
    }

    return (string) json_encode($data + array('sealed' => array('base' => (string) $note['base'], 'rate' => (string) $note['rate'])));
}

/**
 * orders.legal_acceptance without the seal's note, for a copy that leaves the
 * store. As it is when it has none. Pure.
 *
 * @param string|null $json
 * @return string|null
 */
function pg_base_move_sealed_strip($json)
{
    $data = is_string($json) ? json_decode($json, true) : null;

    if (!is_array($data) || !array_key_exists('sealed', $data)) {
        return $json;
    }

    unset($data['sealed']);

    return (string) json_encode($data);
}

/**
 * The seal's note of an order: the session's of its visitor, else the one the
 * order keeps, null when there is none. Pure.
 *
 * @param int         $order_id
 * @param array|null  $session  $_SESSION['ecommerce']['sealed_rate']
 * @param string|null $json     orders.legal_acceptance
 * @return array|null  base, rate
 */
function pg_base_move_sealed_note($order_id, $session, $json)
{
    if (is_array($session) && ((int) ($session['order_id'] ?? 0) === (int) $order_id) && isset($session['base'], $session['rate'])) {
        return array('base' => (string) $session['base'], 'rate' => (string) $session['rate']);
    }

    $data = is_string($json) ? json_decode($json, true) : null;

    if (is_array($data) && isset($data['sealed']['base'], $data['sealed']['rate']) && is_string($data['sealed']['base']) && is_string($data['sealed']['rate'])) {
        return array('base' => $data['sealed']['base'], 'rate' => $data['sealed']['rate']);
    }

    return null;
}

/**
 * Whether the orders' part has written today's rate on a cart in a third
 * currency, by the move's record. Pure.
 *
 * @param array $move
 * @param array $order  id, order_date (a cart's start), charged_rate
 * @return bool|null  null when it cannot be told
 */
function pg_base_move_cart_reached(array $move, array $order)
{
    $id = (int) $order['id'];
    $started = (int) $order['order_date'];
    $place = $move['places']['orders'] ?? array();

    if (!isset($place['before'], $place['top'])) {
        return ($started < (int) $move['at']) ? true : null;
    }

    if ($id >= (int) $place['top']) {
        return null;
    }

    if (pg_base_move_next_part($move, pg_base_move_parts()) === 'orders') {
        foreach ((array) ($move['batch']['writes'] ?? array()) as $write) {
            if (!in_array($id, array_map('intval', (array) $write['ids']), true)) {
                continue;
            }

            foreach (array('set' => true, 'was' => false) as $side => $reached) {
                if (pg_store_currency_rate_storable($order['charged_rate']) === pg_store_currency_rate_storable($write[$side]['charged_rate'] ?? '')) {
                    return $reached;
                }
            }

            return null;
        }

        if (in_array($id, array_map('intval', (array) $move['again']), true)) {
            return null;
        }
    }

    return (($place['stage'] ?? '') !== 'carts') || ($id >= (int) $place['before']);
}

/**
 * Against which base the rate of an incomplete order in a third currency was
 * sealed: 'old', 'new', 'unknown', or '' for an order or a request the move
 * says nothing of. Never a guess: a rate is multiplied for 'old' alone, and an
 * order without a note is 'unknown'. Pure.
 *
 * @param array      $order    id, status, order_date, charged_currency,
 *                             charged_rate
 * @param array|null $sealed   pg_base_move_sealed_note()
 * @param array|null $move     pg_base_move_decode()
 * @param string     $base     the base's code as the request read it
 * @param int        $began    when the request began
 * @param bool|null  $reached  pg_base_move_cart_reached(); null also when the
 *                             job knew no rate to write
 * @return string
 */
function pg_base_move_market_sealed(array $order, $sealed, $move, $base, $began, $reached)
{
    $code = pg_order_currency_code($order['charged_currency'] ?? '');

    if (!is_array($move) || ((string) ($order['status'] ?? '') !== 'incomplete')
        || in_array($code, array('', $move['old'], $move['new']), true) || ((float) ($order['charged_rate'] ?? 0) <= 0)) {
        return '';
    }

    $old_request = (pg_base_move_request_values('', $base, $move, $began) !== array());

    if (!$old_request && (pg_order_currency_code($base) !== $move['new'])) {
        return '';
    }

    // Begun after the whole move: not one of those around it.
    if (!pg_base_move_is_open($move) && ((int) $order['order_date'] > (int) $move['finished'])) {
        return '';
    }

    if (is_array($sealed)) {
        if ($sealed['base'] === $move['new']) {
            return 'new';
        }

        if ($sealed['base'] !== $move['old']) {
            return 'unknown';
        }

        // Both as the column writes them: compared as text, never as numbers.
        if ($sealed['rate'] === (string) $order['charged_rate']) {
            return 'old';
        }

        // Written since: by the job, or by nobody this request knows of.
        return ($reached === true) ? 'new' : 'unknown';
    }

    return 'unknown';
}

/**
 * The rate to the new base for pg_base_move_market_sealed()'s answer, by the
 * job's own rule for an old order (pg_base_move_order_values()): 0 for one
 * the column cannot keep. '' when the order keeps its rate. Pure.
 *
 * @param string $sealed  old, new, unknown or ''
 * @param array  $order   charged_currency, charged_rate
 * @param array  $move
 * @return string
 */
function pg_base_move_market_rate($sealed, array $order, array $move)
{
    if ($sealed === 'unknown') {
        return '0.00000000';
    }

    if ($sealed !== 'old') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');

    $values = pg_base_move_order_values(array(
        'status' => 'complete',
        'order_date' => 0,
        'charged_currency' => $order['charged_currency'],
        'charged_rate' => $order['charged_rate'],
    ), $move);

    // The same rate again (a move at 1) needs no write.
    return ($values === null) ? '' : $values['rate'];
}

/**
 * The columns of a market's order in a third currency that completes around
 * the move. The rate is settled here, so the job must leave the order alone:
 * it takes an order placed up to the move's second for one of the old base
 * and would multiply the rate again. While the new base is not written yet
 * the move may still be given up: then the order is left to the job, as one
 * placed before the move. Pure.
 *
 * @param string $sealed      pg_base_move_market_sealed()
 * @param array  $order       id, charged_currency, charged_rate
 * @param array  $move
 * @param int    $order_date  the date the completion writes
 * @param bool   $written     the new base is in the database
 * @return array  charged_rate, order_date; those that change
 */
function pg_base_move_market_values($sealed, array $order, array $move, $order_date, $written)
{
    $at = (int) $move['at'];

    if ($sealed === '') {
        return array();
    }

    if (!$written && ((int) $order['id'] < (int) ($move['places']['orders']['top'] ?? 0))) {
        return ((int) $order_date > $at) ? array('order_date' => $at) : array();
    }

    $rate = pg_base_move_market_rate($sealed, $order, $move);
    $values = ($rate === '') ? array() : array('charged_rate' => $rate);

    if (pg_base_move_is_open($move) && ((int) $order_date <= $at)) {
        $values['order_date'] = $at + 1;
    }

    return $values;
}

/**
 * An order in a third currency as it is stored now and against which base its
 * rate was sealed, read while the move's record stands still.
 *
 * @param int    $order_id
 * @param array  $move
 * @param string $base
 * @param int    $began
 * @return array  order, sealed (pg_base_move_market_sealed()), move
 */
function pg_base_move_market_read($order_id, array $move, $base, $began)
{
    $legal = pg_schema_has('orders', 'legal_acceptance') ? 'legal_acceptance' : 'NULL AS legal_acceptance';
    $order = array();
    $reached = null;

    for ($attempt = 0; $attempt < 100; $attempt++) {
        if ($attempt > 0) {
            usleep(20000);
        }

        $text = pg_base_move_read();
        $move = pg_base_move_decode((string) $text) ?? $move;
        $order = db_item("SELECT id, status, order_date, charged_currency, charged_rate, " . $legal . " FROM orders WHERE id = '" . (int) $order_id . "'");

        if (!is_array($order) || in_array(pg_order_currency_code($order['charged_currency']), array('', $move['old'], $move['new']), true)) {
            return array('order' => array(), 'sealed' => '', 'move' => $move);
        }

        if (pg_base_move_read() === $text) {
            $reached = pg_base_move_cart_reached($move, $order);
            break;
        }
    }

    // A currency without a rate today is passed over by the job.
    if (($reached === true) && (pg_order_today_rate($order['charged_currency']) <= 0)) {
        $reached = null;
    }

    $note = pg_base_move_sealed_note($order_id, $_SESSION['ecommerce']['sealed_rate'] ?? null, $order['legal_acceptance']);

    return array('order' => $order, 'sealed' => pg_base_move_market_sealed($order, $note, $move, $base, $began, $reached), 'move' => $move);
}

/**
 * What the completion of a market's order around the move leaves for the rest
 * of the same request: the rate the order had when its checkout worked its
 * cards out, and whether its rate was set to 0. A call with $row keeps them.
 *
 * @param int        $order_id
 * @param array|null $row  rate, unknown
 * @return array|null
 */
function pg_base_move_completed($order_id, $row = null)
{
    static $orders = array();

    if ($row !== null) {
        $orders[(int) $order_id] = $row;
    }

    return $orders[(int) $order_id] ?? null;
}

/**
 * The columns pg_order_complete() adds to its own. One small read, of the
 * record as it is now: the request began before the move, so nothing it read
 * earlier tells it. The order is read only on a shop that moved.
 *
 * @param int $order_id
 * @param int $order_date  the date the completion writes
 * @return array  charged_currency, charged_rate, order_date; array() for none
 */
function pg_base_move_completion_values($order_id, $order_date)
{
    $move = pg_base_move_now();
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $began = (int) ($_SERVER['REQUEST_TIME'] ?? 0);
    $old_request = (pg_base_move_request_values('', $base, $move, $began) !== array());

    if (($move === null) || (!$old_request && (pg_order_currency_code($base) !== $move['new']))) {
        return array();
    }

    $order = db_item("SELECT charged_currency FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return array();
    }

    if (in_array(pg_order_currency_code($order['charged_currency']), array('', $move['old'], $move['new']), true)) {
        return pg_base_move_request_values($order['charged_currency'], $base, $move, $began);
    }

    $read = pg_base_move_market_read($order_id, $move, $base, $began);
    $written = !$old_request || (pg_base_move_old_request() !== null);
    $values = pg_base_move_market_values($read['sealed'], $read['order'], $read['move'], $order_date, $written);

    if ($read['sealed'] !== '') {
        pg_base_move_completed($order_id, array(
            'rate' => (float) $read['order']['charged_rate'],
            'unknown' => ($read['sealed'] === 'unknown') && isset($values['charged_rate']),
        ));
    }

    return $values;
}

/**
 * The Site Log line of an order completed with a rate of 0, as nothing says
 * which base its rate was sealed against. Only the request that completed the
 * order asks.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return void
 */
function pg_base_move_completed_log($order_id, $order_number)
{
    $row = pg_base_move_completed($order_id);

    if (($row === null) || !$row['unknown']) {
        return;
    }

    log_activity(pg_log_lang(array(
        'string' => 'Order #{var:1} was completed while the shop moved to another base currency, and it cannot be told which base its exchange rate was for. Its rate is kept as not known, so it counts as 0 in totals kept in the base currency.',
        'vars' => array($order_number),
    )), 'SYSTEM');
}

/**
 * The rate to the new base of a cart in a third currency that the visitor of
 * a request of the new base comes back to pay: its cards are in the new base
 * already. $rate for every other one.
 *
 * @param int        $order_id
 * @param float|null $rate  pg_order_card_rate()
 * @return float|null
 */
function pg_base_move_market_cart_rate($order_id, $rate)
{
    $move = pg_base_move_now();
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';

    if (($move === null) || (pg_order_currency_code($base) !== $move['new'])) {
        return $rate;
    }

    $read = pg_base_move_market_read($order_id, $move, $base, (int) ($_SERVER['REQUEST_TIME'] ?? 0));

    if ($read['sealed'] !== 'old') {
        return $rate;
    }

    $moved = (float) pg_base_move_market_rate('old', $read['order'], $read['move']);

    return ($moved > 0) ? $moved : $rate;
}

/**
 * Whether a cart's figures were written in another base than the shop has
 * now. The note is the visitor's session's: the base, and the moment of the
 * move's record then, so a base that went and came back is seen too. Without
 * a note the cart's start tells it only when it is later than the whole move.
 * Pure.
 *
 * @param array|null $note     order_id, base, move
 *                             ($_SESSION['ecommerce']['cart_base'])
 * @param int        $order_id
 * @param int        $started  orders.order_date of the cart
 * @param array|null $move     pg_base_move_decode()
 * @param string     $base     the base's code as the request read it
 * @return bool
 */
function pg_base_move_cart_stale($note, $order_id, $started, $move, $base)
{
    $base = pg_order_currency_code($base);

    if (!is_array($move) || ($base !== $move['new'])) {
        return false;
    }

    if (is_array($note) && ((int) ($note['order_id'] ?? 0) === (int) $order_id)) {
        return ((string) ($note['base'] ?? '') !== $base) || ((int) ($note['move'] ?? 0) !== (int) $move['at']);
    }

    return pg_base_move_is_open($move) || ((int) $started <= (int) $move['finished']);
}

/**
 * Notes in the visitor's session that the cart is priced in the request's
 * base as a whole.
 *
 * @param int  $order_id
 * @param int  $at       the moment of the move's record read before the cart
 *                       was priced, 0 for a shop that never moved
 * @param bool $confirm  it was priced again because the base changed: the
 *                       next submit shows the new amounts first
 * @return void
 */
function pg_base_move_cart_note($order_id, $at, $confirm = false)
{
    $_SESSION['ecommerce']['cart_base'] = array(
        'order_id' => (int) $order_id,
        'base' => pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''),
        'move' => (int) $at,
        'confirm' => (bool) $confirm,
    );
}

/**
 * Whether the session's cart has to be priced again, as the shop has moved to
 * another base since its figures were written. One small read of the move's
 * record.
 *
 * @param int $order_id
 * @return int|null  the moment of that move, null for a cart that stays
 */
function pg_base_move_cart_behind($order_id)
{
    $note = $_SESSION['ecommerce']['cart_base'] ?? null;
    $noted = is_array($note) && ((int) ($note['order_id'] ?? 0) === (int) $order_id);
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $move = pg_base_move_now();
    $at = ($move === null) ? 0 : (int) $move['at'];
    $started = (($move === null) || $noted) ? 0 : (int) db_value("SELECT order_date FROM orders WHERE id = '" . (int) $order_id . "'");

    if (pg_base_move_cart_stale($note, $order_id, $started, $move, $base)) {
        return $at;
    }

    if (!$noted) {
        pg_base_move_cart_note($order_id, $at);
    }

    return null;
}

/**
 * Asked before a payment is: whether the amounts were written again because
 * the shop's base changed and the customer has not confirmed them since. The
 * cart is priced again here when no page did it yet. True once for a change.
 *
 * While the shop's prices are not converted no order is placed: the sentence
 * is marked on the checkout's form, which sends the customer back to it.
 *
 * @param int $order_id
 * @return bool
 */
function pg_base_move_cart_confirm($order_id)
{
    if (pg_base_move_sale_held()) {
        include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
        $checkout = new liveform(pg_base_move_sale_checkout(get_included_files()));
        $checkout->mark_error('', pg_base_move_sale_text());

        return false;
    }

    pg_market_cart_sync();

    $note = $_SESSION['ecommerce']['cart_base'] ?? null;

    if (!is_array($note) || ((int) ($note['order_id'] ?? 0) !== (int) $order_id) || empty($note['confirm'])) {
        return false;
    }

    $_SESSION['ecommerce']['cart_base']['confirm'] = false;

    return true;
}

/**
 * Writes the columns on an order still incomplete that has the currency it
 * was read with.
 *
 * @param array $order   id, charged_currency
 * @param array $values  charged_currency, charged_rate; array() writes nothing
 * @return array  the order with them
 */
function pg_base_move_order_keep(array $order, array $values)
{
    if (($values === array()) || empty($order['id'])) {
        return $order;
    }

    db_q("UPDATE orders SET charged_currency = ?, charged_rate = ? WHERE id = ? AND status = 'incomplete' AND charged_currency = ?",
        array($values['charged_currency'], $values['charged_rate'], (string) (int) $order['id'], (string) ($order['charged_currency'] ?? '')));

    return $values + $order;
}

/**
 * The order a service's message is about, in the currency its payment was
 * asked in, written on it when the move left it out. No query unless the
 * payment's currency is another than the order's.
 *
 * @param array      $answer  pg_payment_answer() of notify()
 * @param array|null $order   pg_payment_notify_order()
 * @return array|null  $order
 */
function pg_base_move_message_order(array $answer, $order)
{
    $asked = pg_base_move_message_currency($answer, $order);

    if (($asked === '') || ($asked === pg_base_move_order_currency($order))) {
        return $order;
    }

    return pg_base_move_order_keep($order, pg_base_move_message_values($answer, $order, (string) BASE_CURRENCY_CODE, pg_base_move_now()));
}

/**
 * The columns of the order a visitor returns to from a payment page, from
 * the currency the payment was asked in. No query unless it is another than
 * the order's.
 *
 * @param array|null $order  the orders row
 * @param array|null $state  what pg_payment_call() kept: currency
 * @return array  charged_currency, charged_rate; array() for none
 */
function pg_base_move_return_values($order, $state)
{
    $asked = is_array($state) ? pg_order_currency_code($state['currency'] ?? '') : '';

    if (($asked === '') || !is_array($order) || !defined('BASE_CURRENCY_CODE') || ($asked === pg_base_move_order_currency($order))) {
        return array();
    }

    return pg_base_move_asked_values($order['charged_currency'] ?? '', $asked, (string) BASE_CURRENCY_CODE, pg_base_move_now());
}
