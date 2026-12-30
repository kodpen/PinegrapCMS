<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The balances' part of the move to another base currency (base_move.php):
 * gift cards and store credit (gift_cards), affiliate commissions not paid
 * yet and referral rewards (commissions), and what each recurring commission
 * profile writes next (recurring_commission_profiles). Each amount is
 * converted at the move's rate (pg_base_move_amount()). A Givex card's
 * balance is kept at the service and is not touched; the lines of a card's
 * past uses (applied_gift_cards) stay as they were written.
 *
 * A balance is spent, given back or paid out only in the new base:
 *   - It is the move's first part, and whoever is about to use a balance
 *     asks for it with pg_base_move_settle(), which converts it there and
 *     then when the job has not. Whether a row was converted is read from
 *     the move's own record or from the mark in the card's notes, never
 *     guessed from its figure.
 *   - The mark is written with the amounts in one statement and nothing
 *     converts a card that carries it, so the job and any number of requests
 *     convert a card once between them. Who writes a card's notes anew waits
 *     for the whole table first, as the mark may go with them.
 *   - Cards of a checkout that is under way are left alone until it ends:
 *     a card is written only under the lock the submit holds
 *     (pg_order_gift_card_use_lock()).
 *   - A request that began before the change still counts in the old base:
 *     pg_base_move_old_request() knows it, and what it writes is converted
 *     where it is written.
 * Rows made after the move was opened are in the new base and are left out
 * by their id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The highest amount a gift card holds (INT UNSIGNED), and a commission until
// its column is widened.
define('PG_BASE_MOVE_BALANCE_MAX', 4294967295);

/**
 * The highest amount a table's converted columns hold.
 *
 * @param string $table
 * @return int
 */
function pg_base_move_balances_max($table)
{
    return (($table === 'gift_cards') || (pg_order_amount_max() <= PG_PRODUCT_PRICE_MAX)) ? PG_BASE_MOVE_BALANCE_MAX : 9007199254740991;
}

/**
 * The tables, in the order they are converted, each with its amount columns.
 *
 * @return array  table => columns
 */
function pg_base_move_balances_tables()
{
    return array(
        'gift_cards' => array('amount', 'balance'),
        'commissions' => array('amount'),
        'recurring_commission_profiles' => array('amount'),
    );
}

/**
 * Which rows of a table are converted. A paid commission is a record of the
 * past; a referral's row is paid from the start, but its amount is what a
 * cancelled order takes back from the card, or a restored one gives again.
 *
 * @param string $table
 * @return string  SQL
 */
function pg_base_move_balances_where($table)
{
    if ($table === 'gift_cards') {
        return '(amount > 0 OR balance > 0)';
    }

    return ($table === 'commissions')
        ? "(amount > 0 AND (status <> 'paid' OR " . pg_referral_row_sql('affiliate_code') . "))"
        : '(amount > 0)';
}

/**
 * The first place: the first table, from its newest id down.
 *
 * @param array $move  old, new, rate
 * @return array|string|null  table, before (ids below it are still to read),
 *                            tops (table => ids below it are older than the
 *                            move); a text when an amount would not fit its
 *                            column in the new currency; null when a read
 *                            failed
 */
function pg_base_move_balances_start(array $move)
{
    $tops = array();

    foreach (pg_base_move_balances_tables() as $table => $columns) {
        $result = db_q("SELECT MAX(id), MAX(" . implode("), MAX(", $columns) . ") FROM " . $table);

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $row = array_map('intval', mysqli_fetch_row($result));
        $tops[$table] = $row[0] + 1;

        if (max(array_slice($row, 1)) * (float) $move['rate'] > pg_base_move_balances_max($table)) {
            return lang(array(
                'string' => 'The shop cannot move to {var:1}: at this rate a gift card, store credit or commission would be higher than the highest amount that can be stored.',
                'vars' => array($move['new']),
            ));
        }
    }

    return array('table' => 'gift_cards', 'before' => $tops['gift_cards'], 'tops' => $tops);
}

/**
 * The mark in a converted card's notes that names the move. Pure.
 *
 * @param array $move
 * @return string
 */
function pg_base_move_balances_token(array $move)
{
    return '[' . $move['old'] . '>' . $move['new'] . ' ' . (int) $move['at'] . ']';
}

/**
 * The writes of the rows read, rows with the same amounts in one. A card
 * that carries the move's mark was converted by a request that needed it:
 * counted, not written. Pure.
 *
 * @param string $table
 * @param array  $rows  id, the amount columns, again (tried in an earlier
 *                      batch), and for a card user_id, moved
 * @param array  $move
 * @return array  writes, counts
 */
function pg_base_move_balances_writes($table, array $rows, array $move)
{
    $columns = pg_base_move_balances_tables()[$table];
    $writes = array();
    $counts = array();

    foreach ($rows as $row) {
        $kind = ($table !== 'gift_cards') ? $table : (((int) ($row['user_id'] ?? 0) > 0) ? 'credit' : 'cards');

        // A row tried again was counted with its first batch.
        if (empty($row['again'])) {
            $counts[$kind] = ($counts[$kind] ?? 0) + 1;
        }

        if (!empty($row['moved'])) {
            continue;
        }

        $was = array();
        $set = array();

        foreach ($columns as $column) {
            $was[$column] = (int) $row[$column];
            $set[$column] = pg_base_move_amount($row[$column], $move['rate'], $move['new']);
        }

        $key = implode('|', $was);

        if (!isset($writes[$key])) {
            $writes[$key] = array('table' => $table, 'ids' => array(), 'was' => $was, 'set' => $set);

            if ($table === 'gift_cards') {
                $writes[$key]['extra'] = 'balances';
            }
        }

        $writes[$key]['ids'][] = (int) $row['id'];
    }

    return array('writes' => array_values($writes), 'counts' => $counts);
}

/**
 * What a card's write has beside its amounts (base_move.php): the line for
 * its notes with the mark that keeps it from being written twice, and the
 * lock a submit spending the card holds. Pure but for pg_log_lang().
 *
 * @param array $move
 * @param array $write
 * @return array  column, token, text, lock
 */
function pg_base_move_balances_extra(array $move, array $write)
{
    $token = pg_base_move_balances_token($move);
    $money = function ($minor) use ($move) {
        return number_format($minor / 100, pg_money_decimals($minor, $move['old']), '.', '') . ' ' . $move['old'];
    };

    return array(
        'column' => 'notes',
        'token' => $token,
        'text' => pg_log_lang(array(
            'string' => 'Converted from {var:1} to {var:2} on {var:3} at the rate 1 {var:1} = {var:4} {var:2}. Before: balance {var:5}, amount {var:6}.',
            'vars' => array($move['old'], $move['new'], date('Y-m-d', (int) $move['at']), $move['rate'], $money($write['was']['balance']), $money($write['was']['amount'])),
        )) . ' ' . $token,
        'lock' => 'pg_gift_card_use_',
    );
}

/**
 * The place after a batch. A table is left only by a batch that read nothing
 * and had no row to try again: until then the record's "again" is of the
 * place's table. Pure.
 *
 * @param array $place
 * @param int   $last   the smallest id read
 * @param int   $read   how many rows were read
 * @param bool  $again  whether rows of an earlier batch were tried again
 * @return array  place, done
 */
function pg_base_move_balances_next(array $place, $last, $read, $again)
{
    if (((int) $read > 0) || $again) {
        $place['before'] = min((int) $place['before'], (int) $last);

        return array('place' => $place, 'done' => false);
    }

    $tables = array_keys($place['tops']);
    $next = (int) array_search($place['table'], $tables, true) + 1;

    if (!isset($tables[$next])) {
        return array('place' => $place, 'done' => true);
    }

    return array('place' => array('table' => $tables[$next], 'before' => $place['tops'][$tables[$next]], 'tops' => $place['tops']), 'done' => false);
}

/**
 * The next batch (base_move.php).
 *
 * @param array $move
 * @param array $place  pg_base_move_balances_start()
 * @param array $again  rows changed between a plan and its write, or cards a
 *                      checkout held: planned from what they hold now
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_balances_plan(array $move, array $place, array $again, $limit)
{
    if ($place === array()) {
        // The part joined the move after it was opened.
        $place = pg_base_move_balances_start($move);

        if (!is_array($place)) {
            return null;
        }
    }

    $table = $place['table'];
    $columns = 'id, ' . implode(', ', pg_base_move_balances_tables()[$table]);
    $params = array();

    if ($table === 'gift_cards') {
        $columns .= pg_credit_owner_select_sql() . ", INSTR(notes, ?) AS moved";
        $params[] = pg_base_move_balances_token($move);
    }

    $rows = array();
    $last = (int) $place['before'];
    $read = 0;
    $left = max(0, (int) $limit - count($again));
    $where = pg_base_move_balances_where($table);
    $queries = array();

    if ($again !== array()) {
        $queries[] = array("SELECT " . $columns . " FROM " . $table . " WHERE id IN (" . implode(', ', array_map('intval', $again)) . ") AND " . $where, $params);
    }

    if ($left > 0) {
        $queries[] = array("SELECT " . $columns . " FROM " . $table . " WHERE id < ? AND " . $where . " ORDER BY id DESC LIMIT " . $left, array_merge($params, array($last)));
    }

    foreach ($queries as $query) {
        $result = db_q($query[0], $query[1]);

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $row['again'] = in_array((int) $row['id'], $again, true);
            $rows[] = $row;

            if (!$row['again']) {
                $last = min($last, (int) $row['id']);
                $read++;
            }
        }
    }

    // Every card is converted: the carts that wait for a payment's answer
    // follow, once more if the run stops here.
    if (($table === 'gift_cards') && ($again === array()) && ($read === 0) && !pg_base_move_applied_refresh()) {
        return null;
    }

    return pg_base_move_balances_next($place, $last, $read, $again !== array()) + pg_base_move_balances_writes($table, $rows, $move);
}

/**
 * The part's line of the Site Log. Pure but for pg_log_lang().
 *
 * @param array $move
 * @param array $counts  cards, credit, commissions, recurring_commission_profiles
 * @return string
 */
function pg_base_move_balances_log(array $move, array $counts)
{
    return pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, balances converted at the rate {var:3}: {var:4} gift cards, {var:5} store credit cards, {var:6} commissions not paid yet or referral rewards, {var:7} recurring commission profiles.',
        'vars' => array(
            $move['old'],
            $move['new'],
            $move['rate'],
            (int) ($counts['cards'] ?? 0),
            (int) ($counts['credit'] ?? 0),
            (int) ($counts['commissions'] ?? 0),
            (int) ($counts['recurring_commission_profiles'] ?? 0),
        ),
    ));
}

/**
 * Whether rows of a table are in the new base, by the move's record. A row
 * of the batch being written counts as not yet. Pure.
 *
 * @param array      $move
 * @param string     $table
 * @param array|null $ids    null for every row of the table
 * @return bool
 */
function pg_base_move_balances_settled(array $move, $table, $ids = null)
{
    if (!pg_base_move_is_open($move) || array_key_exists('balances', $move['done'])) {
        return true;
    }

    $place = $move['places']['balances'] ?? array();

    if (empty($place['tops'])) {
        return false;
    }

    $tables = array_keys($place['tops']);
    $here = array_search($place['table'], $tables, true);
    $asked = array_search($table, $tables, true);

    if ($asked < $here) {
        return true;
    }

    if ($ids === null) {
        return false;
    }

    $waiting = array();

    if ($asked === $here) {
        $waiting = array_map('intval', (array) $move['again']);

        foreach ((array) ($move['batch']['writes'] ?? array()) as $write) {
            $waiting = array_merge($waiting, $write['ids']);
        }
    }

    foreach ($ids as $id) {
        $id = (int) $id;

        // While the batch is written the place still stands before it.
        if (($id < (int) $place['tops'][$table]) && (($asked > $here) || ($id < (int) $place['before']) || in_array($id, $waiting, true))) {
            return false;
        }
    }

    return true;
}

/**
 * Converts cards a request needs, those the job has not reached. Each is
 * written under the lock a submit holds, so a checkout under way ends first;
 * the request that holds the lock itself gets it again.
 *
 * @param array $move   an open move whose new base is written
 * @param array $ids
 * @param float $until  microtime(true) to wait until for a card in use
 * @return bool  false when one of them is still in the old base
 */
function pg_base_move_cards_settle(array $move, array $ids, $until)
{
    $token = pg_base_move_balances_token($move);
    $top = (int) ($move['places']['balances']['tops']['gift_cards'] ?? 0);
    $ids = array_filter(array_unique(array_map('intval', $ids)), function ($id) use ($top) {
        return ($id > 0) && ($id < $top);
    });

    if ($top <= 0) {
        return false;
    }

    // In one order, so two requests with the same cards do not wait for each
    // other.
    sort($ids);

    foreach ($ids as $id) {
        $query = array("SELECT id, amount, balance FROM gift_cards WHERE id = ? AND INSTR(notes, ?) = 0 AND " . pg_base_move_balances_where('gift_cards'), array($id, $token));
        $result = db_q($query[0], $query[1]);

        if (!($result instanceof mysqli_result)) {
            return false;
        }

        if (mysqli_num_rows($result) === 0) {
            continue;
        }

        $lock = "'" . e('pg_gift_card_use_' . $id) . "'";

        if ((int) db_value("SELECT GET_LOCK(" . $lock . ", " . max(0, (int) ceil($until - microtime(true))) . ")") !== 1) {
            return false;
        }

        // Read again under the lock; a third time when somebody without one
        // (a staff member's void) wrote it in between.
        $done = false;

        for ($attempt = 0; !$done && ($attempt < 3); $attempt++) {
            $result = db_q($query[0], $query[1]);
            $row = ($result instanceof mysqli_result) ? mysqli_fetch_assoc($result) : false;

            if ($row === null) {
                $done = true;
            } elseif ($row !== false) {
                $write = pg_base_move_balances_writes('gift_cards', array($row), $move)['writes'][0];
                $sql = pg_base_move_write_query($write, pg_base_move_balances_extra($move, $write));
                $done = db_q($sql[0], $sql[1]) && (mysqli_affected_rows(db::$con) === 1);
            }
        }

        db_value("SELECT RELEASE_LOCK(" . $lock . ")");

        if (!$done) {
            return false;
        }
    }

    return true;
}

/**
 * Whether this request holds the locks of cards that are all still in the
 * old base: nobody converts them before it ends.
 *
 * @param array $ids
 * @return bool
 */
function pg_base_move_cards_held(array $ids)
{
    $move = pg_base_move_old_request(false);
    $ids = array_values(array_unique(array_map('intval', $ids)));

    foreach ($ids as $id) {
        if ((int) db_value("SELECT IS_USED_LOCK('pg_gift_card_use_" . $id . "') = CONNECTION_ID()") !== 1) {
            return false;
        }
    }

    $top = (int) ($move['places']['balances']['tops']['gift_cards'] ?? 0);

    return (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE id IN (" . implode(', ', $ids) . ") AND id < " . $top . " AND INSTR(notes, '" . e(pg_base_move_balances_token($move)) . "') = 0") === count($ids);
}

/**
 * The balance a cart remembers of each card it was given
 * (applied_gift_cards.old_balance) becomes the card's own again: noted
 * before the move, it is in the old base. Rows of a placed order that was
 * paid with the card are left as they are. Safe to do any number of times.
 *
 * @param int $order_id  0 for every cart
 * @return bool
 */
function pg_base_move_applied_refresh($order_id = 0)
{
    return (bool) db_q("UPDATE applied_gift_cards
        INNER JOIN gift_cards ON gift_cards.id = applied_gift_cards.gift_card_id
        SET applied_gift_cards.old_balance = gift_cards.balance
        WHERE " . (((int) $order_id > 0) ? "applied_gift_cards.order_id = " . (int) $order_id . " AND " : '') . "applied_gift_cards.givex = 0
            AND applied_gift_cards.amount = 0
            AND applied_gift_cards.new_balance = 0
            AND applied_gift_cards.old_balance <> gift_cards.balance");
}

/**
 * The balances of an order's cards brought in line before its rate is given
 * (pg_order_card_rate_for()): the cards not redeemed yet are converted, and
 * the balance the order remembers of each (applied_gift_cards.old_balance)
 * is the card's own again, as it may have been noted before the move.
 *
 * @param array      $order  id, status
 * @param float|null $rate   pg_order_card_rate()
 * @return float|null  null when a placed order's cards could not be
 *                     converted in time: they pay nothing, and the order
 *                     waits for its payment
 */
function pg_base_move_order_cards_rate(array $order, $rate)
{
    return pg_db_not_keeping(function () use ($order, $rate) {
        $placed = ((string) $order['status'] !== 'incomplete');
        $order_id = (int) $order['id'];

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

        // A request of the old base that completed a market's order rebased its
        // rate; the cards are used at the rate the checkout worked them out at.
        $completed = pg_base_move_completed($order_id);

        if (($completed !== null) && (pg_base_move_old_request() !== null)) {
            $rate = ($completed['rate'] > 0) ? $completed['rate'] : null;
        }

        $cards = db_values("SELECT gift_card_id FROM applied_gift_cards WHERE order_id = '" . $order_id . "' AND givex = '0' AND amount = 0 AND new_balance = 0");
        $cards = is_array($cards) ? array_map('intval', $cards) : array();

        if ($cards !== array()) {
            // A checkout that began before the change and holds its cards ends in
            // the base it began in; the cards are converted after it.
            if ((pg_base_move_old_request() !== null) && pg_base_move_cards_held($cards)) {
                return $rate;
            }

            // Asked again when the base is found changed after the first answer,
            // which may have been given a moment before the change.
            if (!pg_base_move_settle('gift_cards', $cards, true)
                || ((pg_base_move_old_request() !== null) && !pg_base_move_settle('gift_cards', $cards, true))) {
                return $placed ? null : $rate;
            }

            pg_base_move_applied_refresh($order_id);

            if (!$placed && ($rate !== null)) {
                $rate = pg_base_move_market_cart_rate($order_id, $rate);
            }
        }

        // The request counts the order in the old base and its cards are in the
        // new one.
        $old = pg_base_move_old_request($cards === array());

        return (($old === null) || ($rate === null)) ? $rate : pg_base_move_handed((float) $rate * (float) $old['rate']);
    });
}

/**
 * Whether what a card left unpaid of an order is only the rounding of the
 * move: the order was priced in the old base (it carries that code at the
 * move's own rate; a market's order priced since has its day's rate), the
 * card's balance is one the move converted, the card cannot pay one more
 * smallest unit of the order's currency, and the shortfall is not more than
 * one smallest unit of the new base in the order's currency, rounded up.
 * Such an order is paid; any other waits for its payment. Pure.
 *
 * @param int        $short  minor units of the order's currency
 * @param array      $order  charged_currency, charged_rate
 * @param array      $card   moved (it carries the move's mark; a Givex card
 *                           never does), taken (base minor units it gave
 *                           now), left (its balance after)
 * @param array|null $move   pg_base_move_decode(), under way or through
 * @return bool
 */
function pg_base_move_card_short_rounded($short, array $order, array $card, $move)
{
    if (!is_array($move) || ((int) $short <= 0) || empty($card['moved']) || (((int) $card['taken'] + (int) $card['left']) <= 0)) {
        return false;
    }

    if ((pg_order_currency_code($order['charged_currency'] ?? '') !== $move['old'])
        || (pg_store_currency_rate_storable($order['charged_rate'] ?? '') !== pg_store_currency_rate_storable($move['rate']))) {
        return false;
    }

    if ((int) $card['left'] >= pg_currency_minor_step($move['old']) * (float) $move['rate']) {
        return false;
    }

    // The margin of pg_order_card_to_base(): a whole quotient stays whole.
    return (int) $short <= (int) ceil(pg_currency_minor_step($move['new']) / (float) $move['rate'] - 1e-6);
}

/**
 * Settles an order whose cards fell short by the move's rounding alone
 * (pg_base_move_card_short_rounded()): the card gives the rest it holds, less
 * than one unit of the order's currency, its use is written as the amount
 * asked of it, so the order's figures add up, and its notes say the
 * difference and where it comes from.
 *
 * @param int    $order_id
 * @param string $order_number
 * @param int    $short  minor units of the order's currency
 * @param array  $uses   the order's cards of this system in the order they
 *                       were used: applied_id, card_id, taken, left, amount
 *                       (minor units of the order's currency)
 * @param int    $actor  the signed-in user (0 for a guest or a service)
 * @return array|null  $uses with what the card gave now; null when the order
 *                     waits for the rest
 */
function pg_base_move_card_short_settle($order_id, $order_number, $short, array $uses, $actor)
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    if (($move === null) || !pg_order_charged_ready()) {
        return null;
    }

    $order = db_item("SELECT charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'");
    $money = function ($minor, $code) {
        return number_format($minor / 100, pg_money_decimals($minor, $code), '.', '') . ' ' . $code;
    };

    // The last card first: it is the one asked for the rest.
    foreach (is_array($order) ? array_reverse($uses, true) : array() as $key => $use) {
        $use['moved'] = ((int) db_value("SELECT INSTR(notes, '" . e(pg_base_move_balances_token($move)) . "') FROM gift_cards WHERE id = '" . (int) $use['card_id'] . "'") > 0);

        if (!pg_base_move_card_short_rounded($short, $order, $use, $move)) {
            continue;
        }

        $asked = (int) $use['amount'] + (int) $short;
        $vars = array($order_number, $money($asked, $move['old']), $money((int) $use['amount'], $move['old']), $money((int) $short, $move['old']), $move['old'], $move['new']);
        $line = ((int) $use['left'] > 0)
            ? pg_log_lang(array(
                'string' => 'Order {var:1}: {var:2} was asked of this card and its balance covered {var:3}. Its rest of {var:7} was taken too. The difference of {var:4} is the rounding of its conversion from {var:5} to {var:6}; the order counts as paid.',
                'vars' => array_merge($vars, array($money((int) $use['left'], $move['new']))),
            ))
            : pg_log_lang(array(
                'string' => 'Order {var:1}: {var:2} was asked of this card and its balance covered {var:3}. The difference of {var:4} is the rounding of its conversion from {var:5} to {var:6}; the order counts as paid.',
                'vars' => $vars,
            ));

        // Only over the balance this order left: a card changed since is not
        // emptied, and the order waits.
        db_q("UPDATE gift_cards
            SET balance = 0,
                notes = CONCAT(notes, IF(notes = '', '', '\n'), ?),
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE (id = ?) AND (balance = ?)", array($line, (string) (int) $actor, (string) (int) $use['card_id'], (int) $use['left'])) or output_error('Query failed.');

        if (mysqli_affected_rows(db::$con) !== 1) {
            return null;
        }

        db_q("UPDATE applied_gift_cards SET amount = ?, new_balance = 0 WHERE id = ?", array((string) $asked, (string) (int) $use['applied_id'])) or output_error('Query failed.');

        $uses[$key]['taken'] = (int) $use['taken'] + (int) $use['left'];
        $uses[$key]['left'] = 0;
        $uses[$key]['amount'] = $asked;

        return $uses;
    }

    return null;
}

/**
 * A card a request just wrote, in the base the card is kept in: a request
 * that began before the change wrote an amount of the old one.
 *
 * @param int  $card_id
 * @param int  $amount  the amount and balance written
 * @param bool $refund  worked out with an order's rate (pg_order_card_rate())
 * @return int  what the card holds now
 */
function pg_base_move_request_card($card_id, $amount, $refund)
{
    $moved = pg_base_move_request_amount($amount, $refund);
    $move = pg_base_move_old_request(false);

    // Settled first: a card written before the move was opened is the job's.
    if (($move === null) || ($refund && pg_base_move_handed()) || !pg_base_move_settle('gift_cards', array((int) $card_id), true)) {
        return (int) $amount;
    }

    $write = array(
        'table' => 'gift_cards',
        'ids' => array((int) $card_id),
        'was' => array('amount' => (int) $amount, 'balance' => (int) $amount),
        'set' => array('amount' => $moved, 'balance' => $moved),
    );
    $query = pg_base_move_write_query($write, pg_base_move_balances_extra($move, $write));
    db_q($query[0], $query[1]);

    return $moved;
}

/**
 * Whether the orders' part has reached an order, by the move's record. Pure.
 *
 * @param array $move
 * @param array $order  id, status, order_date
 * @return bool|null  null while the batch it is in is being written
 */
function pg_base_move_order_reached(array $move, array $order)
{
    $place = $move['places']['orders'] ?? array();
    $id = (int) $order['id'];

    if (!pg_base_move_is_open($move) || array_key_exists('orders', $move['done']) || ($id >= (int) ($place['top'] ?? 0))
        || ((string) $order['status'] === 'incomplete') || ((int) $order['order_date'] > (int) $move['at'])) {
        return true;
    }

    if (pg_base_move_next_part($move, pg_base_move_parts()) === 'orders') {
        foreach ((array) ($move['batch']['writes'] ?? array()) as $write) {
            if (in_array($id, $write['ids'], true)) {
                return null;
            }
        }

        if (in_array($id, array_map('intval', (array) $move['again']), true)) {
            return false;
        }
    }

    return ($place['stage'] === 'placed') && ($id >= (int) $place['before']);
}

/**
 * The rate to the new base of an order charged in a third currency, whether
 * the orders' part has rebased it or not: a refund as store credit asks for
 * it while the job runs.
 *
 * @param int $order_id
 * @return float|null  null when it is not known
 */
function pg_base_move_third_rate($order_id)
{
    for ($attempt = 0; $attempt < 100; $attempt++) {
        if ($attempt > 0) {
            usleep(20000);
        }

        $text = pg_base_move_read();
        $move = pg_base_move_decode((string) $text);
        $order = db_item("SELECT id, status, order_date, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'");

        // The order was read while the record stood still, or once more.
        if (!is_array($order) || ($move === null) || (pg_base_move_read() !== $text)) {
            continue;
        }

        $reached = pg_base_move_order_reached($move, $order);

        if ($reached === null) {
            continue;
        }

        $rate = (float) $order['charged_rate'] * ($reached ? 1.0 : (float) $move['rate']);

        return ($rate > 0) ? $rate : null;
    }

    return null;
}
