<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What refunded units of an order had given its buyer, taken back with their
 * money: folder access and membership days, by a return's refund and by View
 * Order's refund by lines alike, and the gift cards the lines sold, which
 * only a refund by lines meets (a return never holds a gift card line). Also
 * what the refund dialog says of it before the press.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

/** Seconds a refund waits for a checkout that is spending one of its gift cards. */
if (!defined('PG_ORDER_REFUND_CARD_WAIT')) {
    define('PG_ORDER_REFUND_CARD_WAIT', 10);
}

/**
 * Takes back the folder access and the membership days of refunded units,
 * each unit once whichever way and in whichever order its refunds came
 * (pg_event_tickets_refund_units()). Asked once the refund is recorded.
 *
 * @param int        $order_id
 * @param array      $quantities order item id => units of this refund
 * @param array|null $return     the return: id, amount (minor units); null for
 *                               the order screen's refund by lines
 * @return void
 */
function pg_order_refund_rights_back($order_id, array $quantities, $return = null)
{
    $by_return = is_array($return);

    if (!$quantities) {
        return;
    }

    $units = pg_event_tickets_refund_units(
        pg_credit_points_order_lines($order_id),
        pg_credit_points_lines_counted($order_id, $by_return ? (int) $return['id'] : 0),
        $quantities,
        $return)[0];

    if ($units) {
        pg_order_folder_access_lines_refunded($order_id, $units, $by_return);
        pg_order_membership_take_back($order_id, $units);
    }
}

/**
 * The marker a refund by lines leaves in its order_refunds note for the gift
 * cards it stopped. It stands before the lines marker, whose readers take
 * what follows it. Pure.
 *
 * @param array $cards gift_cards rows with id
 * @return string 'gift-cards:12,15'; '' for none
 */
function pg_order_refund_cards_marker(array $cards)
{
    return $cards ? 'gift-cards:' . implode(',', array_map('intval', array_column($cards, 'id'))) : '';
}

/**
 * The gift cards the markers in these notes name. Pure.
 *
 * @param array $notes order_refunds.notes values
 * @return int[] gift_cards ids
 */
function pg_order_refund_cards_noted(array $notes)
{
    $ids = array();

    foreach ($notes as $note) {
        if (preg_match('/(?:^|\s)gift-cards:([\d,]+)/', (string) $note, $found)) {
            $ids = array_merge($ids, array_map('intval', explode(',', $found[1])));
        }
    }

    return $ids;
}

/**
 * The cards of lines refunded by notes that name no cards: a refund whose
 * money turned out to have gone while the order was cancelled finds them
 * expired by the cancellation and stops none itself. A card still valid on
 * the day of the refund was kept by it. Pure.
 *
 * @param array  $cards   gift_cards rows no marker names, as
 *                        pg_order_refund_cards_pick() takes them
 * @param array  $refunds order_refunds rows: notes, day (Y-m-d)
 * @param array  $kept    order item id => units the line keeps
 * @param string $today   Y-m-d
 * @return int[] gift_cards ids
 */
function pg_order_refund_cards_unmarked(array $cards, array $refunds, array $kept, $today)
{
    $ids = array();

    foreach ($refunds as $refund) {
        if (pg_order_refund_cards_noted(array($refund['notes']))) {
            continue;
        }

        $expired = array_filter($cards, function ($card) use ($refund, $ids) {
            return ((string) $card['expiration_date'] !== '0000-00-00') && ((string) $card['expiration_date'] < (string) $refund['day'])
                && !in_array((int) $card['id'], $ids, true);
        });
        $stop = pg_order_refund_cards_pick($expired, pg_credit_points_screen_noted(array($refund['notes'])), $kept, $today, true)['stop'];
        $ids = array_merge($ids, array_map('intval', array_column($stop, 'id')));
    }

    return $ids;
}

/**
 * The gift cards of an order its refunds by lines stopped. A restore of the
 * order leaves them so.
 *
 * @param int $order_id
 * @return int[] gift_cards ids
 */
function pg_order_refund_cards_stopped_ids($order_id)
{
    if (!pg_schema_has('order_refunds', 'notes')) {
        return array();
    }

    $refunds = db_items("SELECT notes, DATE(created_at) AS day FROM order_refunds WHERE (order_id = '" . (int) $order_id . "') AND (refund_type = 'refund') AND (notes LIKE '%lines:%') ORDER BY id");
    $refunds = is_array($refunds) ? $refunds : array();
    $noted = pg_order_refund_cards_noted(array_column($refunds, 'notes'));
    $cards = $refunds ? db_items("SELECT id, order_item_id, quantity_number, amount, balance, expiration_date FROM gift_cards WHERE order_id = '" . (int) $order_id . "' ORDER BY id") : array();

    if (!$cards) {
        return $noted;
    }

    $kept = array_column(pg_order_folder_access_held(pg_credit_points_order_lines($order_id), pg_credit_points_order_refunded($order_id)['returned']), 'quantity', 'order_item_id');

    return array_merge($noted, pg_order_refund_cards_unmarked(array_filter($cards, function ($card) use ($noted) {
        return !in_array((int) $card['id'], $noted, true);
    }), $refunds, $kept, date('Y-m-d')));
}

/**
 * Which gift cards stop when units of their lines are refunded: as many as a
 * line has beyond the units it keeps, at most the units refunded, so a unit
 * whose card was not made yet needs none. A card still valid goes before an
 * expired one, the last unit's first. A card with less than its worth on it
 * was used and never goes. Pure.
 *
 * @param array  $cards   gift_cards rows not stopped by a refund yet: id,
 *                        order_item_id, quantity_number, amount, balance,
 *                        expiration_date
 * @param array  $units   order item id => units refunded
 * @param array  $kept    order item id => units the line keeps after it
 * @param string $today   Y-m-d
 * @param bool   $gone    the money went out already: the unused cards stop,
 *                        and a used one holds nothing back
 * @return array stop (the rows that go), used (the used card that keeps its
 *               line from being refunded, null for none)
 */
function pg_order_refund_cards_pick(array $cards, array $units, array $kept, $today, $gone = false)
{
    $picked = array('stop' => array(), 'used' => null);

    foreach ($units as $item_id => $count) {
        $own = array_values(array_filter($cards, function ($card) use ($item_id) {
            return (int) $card['order_item_id'] === (int) $item_id;
        }));
        $unused = array_values(array_filter($own, function ($card) {
            return (int) $card['balance'] >= (int) $card['amount'];
        }));
        $needed = max(0, min((int) $count, count($own) - (int) ($kept[$item_id] ?? 0)));

        if (!$gone && ($needed > count($unused))) {
            foreach ($own as $card) {
                if ((int) $card['balance'] < (int) $card['amount']) {
                    return array('stop' => array(), 'used' => $card);
                }
            }
        }

        usort($unused, function ($a, $b) use ($today) {
            $expired = function ($card) use ($today) {
                return (int) (((string) $card['expiration_date'] !== '0000-00-00') && ((string) $card['expiration_date'] < $today));
            };

            return ($expired($a) - $expired($b)) ?: ((int) $b['quantity_number'] - (int) $a['quantity_number']);
        });

        $picked['stop'] = array_merge($picked['stop'], array_slice($unused, 0, $needed));
    }

    return $picked;
}

/**
 * pg_order_refund_cards_pick() for units of an order about to be refunded.
 *
 * @param int   $order_id
 * @param array $units order item id => units, not recorded as refunded yet
 * @param bool  $gone  as for pg_order_refund_cards_pick()
 * @return array stop, used
 */
function pg_order_refund_cards($order_id, array $units, $gone = false)
{
    $none = array('stop' => array(), 'used' => null);
    $ids = implode(', ', array_filter(array_map('intval', array_keys($units))));

    if ($ids === '') {
        return $none;
    }

    $cards = db_items(
        "SELECT id, code, order_item_id, quantity_number, amount, balance, expiration_date, recipient_email_address" . pg_credit_owner_select_sql() . "
        FROM gift_cards
        WHERE (order_id = '" . (int) $order_id . "') AND (order_item_id IN (" . $ids . "))
        ORDER BY order_item_id, quantity_number, id");

    if (!is_array($cards) || !$cards) {
        return $none;
    }

    $stopped = pg_order_refund_cards_stopped_ids($order_id);
    $returned = pg_credit_points_order_refunded($order_id)['returned'];
    $kept = array();

    foreach (pg_order_folder_access_held(pg_credit_points_order_lines($order_id), $returned) as $line) {
        $id = (int) $line['order_item_id'];
        $kept[$id] = max(0, $line['quantity'] - (int) ($units[$id] ?? 0));
    }

    return pg_order_refund_cards_pick(array_filter($cards, function ($card) use ($stopped) {
        return !in_array((int) $card['id'], $stopped, true);
    }), $units, $kept, date('Y-m-d'), $gone);
}

/**
 * Why a line whose gift card was used is not refunded, or not as many units
 * of it. Plain text.
 *
 * @param array $card gift_cards row
 * @return string
 */
function pg_order_refund_card_used_text(array $card)
{
    return lang(array(
        'string' => 'Money was already taken from the gift card {var:1}, so it cannot be refunded. Leave it out of the refund.',
        'vars'   => array(pg_gift_card_log_code($card['code']))));
}

/**
 * Sends a refund whose lines sold gift cards. The cards are locked as a
 * checkout locks them, the plan is made again on what they hold then, and
 * they expire before the payment service is asked, so none is spent between
 * the two. A refund the service refuses, or gives no clear answer to, books
 * nothing, and the cards get their dates back.
 *
 * @param array    $plan  pg_order_refund_plan(), ok, with cards
 * @param callable $again makes the plan again
 * @param callable $send  sends the plan it is given
 * @return array what $send or $again answers, or the plan refused with the
 *               code gift_card_busy
 */
function pg_order_refund_cards_send(array $plan, $again, $send)
{
    $busy = array('ok' => false, 'code' => 'gift_card_busy', 'field' => 'lines',
        'error' => lang('An order is using a gift card of these lines right now. Nothing was refunded. Try again in a moment.'));
    $cards = $plan['cards'];
    $locks = pg_gift_card_use_lock_names(array_map(function ($card) {
        return array('gift_card_id' => $card['id'], 'user_id' => $card['user_id'] ?? 0);
    }, $cards));

    if (!pg_payment_refund_locks_take($locks, PG_ORDER_REFUND_CARD_WAIT)) {
        return $busy + $plan;
    }

    try {
        $plan = $again();

        if (!$plan['ok']) {
            return $plan;
        }

        if ((array_column($plan['cards'], 'id') !== array_column($cards, 'id')) || !pg_order_refund_cards_stop($plan['cards'])) {
            return $busy + $plan;
        }

        $done = $send($plan);

        if (!$done['ok']) {
            pg_order_refund_cards_put_back($plan['cards']);
        }

        return $done;
    } finally {
        pg_payment_refund_locks_release($locks);
    }
}

// The day a card stopped now was last valid on.
function pg_order_refund_cards_last_day()
{
    return date('Y-m-d', strtotime('-1 day'));
}

// Whether the card is still valid, so its date changes when it stops. Pure.
function pg_order_refund_card_valid(array $card, $last_day)
{
    return ((string) $card['expiration_date'] === '0000-00-00') || ((string) $card['expiration_date'] > $last_day);
}

/**
 * Expires gift cards, each only while it holds what was read. All or none.
 *
 * @param array $cards gift_cards rows: id, balance, expiration_date
 * @return bool false when one changed meanwhile
 */
function pg_order_refund_cards_stop(array $cards)
{
    $last_day = pg_order_refund_cards_last_day();
    $stopped = array();

    foreach ($cards as $card) {
        if (!pg_order_refund_card_valid($card, $last_day)) {
            continue;
        }

        db("UPDATE gift_cards SET expiration_date = '" . $last_day . "'
            WHERE (id = '" . (int) $card['id'] . "') AND (balance = '" . (int) $card['balance'] . "') AND (expiration_date = '" . e($card['expiration_date']) . "')");

        if (mysqli_affected_rows(db::$con) !== 1) {
            pg_order_refund_cards_put_back($stopped);

            return false;
        }

        $stopped[] = $card;
    }

    return true;
}

/**
 * Gives gift cards the dates they had before pg_order_refund_cards_stop().
 *
 * @param array $cards the rows as they were read
 * @return void
 */
function pg_order_refund_cards_put_back(array $cards)
{
    foreach ($cards as $card) {
        db("UPDATE gift_cards SET expiration_date = '" . e($card['expiration_date']) . "' WHERE id = '" . (int) $card['id'] . "'");
    }

    pg_order_refund_cards_of_cancelled($cards);
}

/**
 * Stops cards whose order was cancelled while a refund of their lines held
 * them: the cancellation found them expired and left them, so with their old
 * dates back they could be spent. They end as the cancellation ends a card,
 * with its note, which a restore of the order reads.
 *
 * @param array $cards rows with id and expiration_date, the date given back
 * @return void
 */
function pg_order_refund_cards_of_cancelled(array $cards)
{
    foreach ($cards as $card) {
        $order = db_item("SELECT orders.order_number, orders.cancelled_at FROM gift_cards INNER JOIN orders ON orders.id = gift_cards.order_id
            WHERE (gift_cards.id = '" . (int) $card['id'] . "') AND (orders.status = 'cancelled')");

        if (!is_array($order) || ((int) $order['cancelled_at'] <= 0)) {
            continue;
        }

        $last_day = date('Y-m-d', strtotime('-1 day', (int) $order['cancelled_at']));

        if (!pg_order_refund_card_valid($card, $last_day)) {
            continue;
        }

        $note = ((string) $card['expiration_date'] === '0000-00-00')
            ? pg_log_lang(array(
                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. It had no expiration date.',
                'vars'   => array($order['order_number'])))
            : pg_log_lang(array(
                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. Its expiration date was {var:2}.',
                'vars'   => array($order['order_number'], $card['expiration_date'])));

        // Over the date given back alone: a cancellation that comes only now
        // expires the card itself.
        db("UPDATE gift_cards
            SET expiration_date = '" . $last_day . "', notes = CONCAT(IF(notes IS NULL OR notes = '', '', CONCAT(notes, '\n')), '" . e($note) . "')
            WHERE (id = '" . (int) $card['id'] . "') AND (expiration_date = '" . e($card['expiration_date']) . "')");

        if ((mysqli_affected_rows(db::$con) === 1) && pg_schema_has('gift_cards', 'email_campaign_id')) {
            db(pg_gift_card_campaign_stop_sql($card['id']));
        }
    }
}

/**
 * What a refund that went through leaves on the cards it stopped: a line in
 * their notes, their waiting e-mail held back, a line on the Site Log.
 *
 * @param array  $order    orders row
 * @param array  $cards    the rows as they were read
 * @param string $log_user as for pg_order_refund_send()
 * @return void
 */
function pg_order_refund_cards_stopped(array $order, array $cards, $log_user = '')
{
    $number = pg_order_log_number($order);
    $mails = $cards && pg_schema_has('gift_cards', 'email_campaign_id');

    foreach ($cards as $card) {
        $note = ((string) $card['expiration_date'] === '0000-00-00')
            ? pg_log_lang(array(
                'string' => 'This gift card was stopped because its line on order #{var:1} was refunded. It had no expiration date.',
                'vars'   => array($number)))
            : pg_log_lang(array(
                'string' => 'This gift card was stopped because its line on order #{var:1} was refunded. Its expiration date was {var:2}.',
                'vars'   => array($number, $card['expiration_date'])));

        db("UPDATE gift_cards
            SET notes = CONCAT(IF(notes IS NULL OR notes = '', '', CONCAT(notes, '\n')), '" . e($note) . "')
            WHERE id = '" . (int) $card['id'] . "'");

        if ($mails) {
            db(pg_gift_card_campaign_stop_sql($card['id']));
        }

        log_activity(pg_log_lang(array(
            'string' => 'The gift card {var:1} was stopped: its line on order #{var:2} was refunded.',
            'vars'   => array(pg_gift_card_log_code($card['code']), $number))), $log_user);
    }
}

/**
 * Whether an order gave its buyer something a refund of its lines takes back
 * and the order still holds: folder access, membership days, gift cards.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_refund_gave($order_id)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return false;
    }

    if (pg_order_rights_user_id($order) > 0) {
        foreach (pg_order_folder_access_lines($order_id) as $line) {
            if (((int) $line['quantity'] > 0) && ((int) $line['private_folder'] > 0)) {
                return true;
            }
        }
    }

    $sold = pg_order_membership_sold($order_id);

    if (($sold !== null) && (pg_order_membership_back_days($sold['lines']) > 0)) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE (order_id = '" . (int) $order_id . "')
        AND ((expiration_date = '0000-00-00') OR (expiration_date >= '" . date('Y-m-d') . "'))") > 0;
}

/**
 * The sentence under the dialog's amount box, which names no line.
 *
 * @param int $order_id
 * @return string plain text, '' when the order gave nothing
 */
function pg_order_refund_amount_text($order_id)
{
    return pg_order_refund_gave($order_id)
        ? lang('A refund of an amount names no line: the folder access, membership days and gift cards this order gave stay. Refunding the whole amount cancels the order and takes them back.')
        : '';
}

/**
 * The used gift cards an order sold and what was spent from each: no refund
 * or cancellation takes that back, so the box says it before the press.
 *
 * @param int        $order_id
 * @param array|null $units    order item id => units, for these lines alone
 * @return array a lang() argument a card, its values plain text
 */
function pg_order_refund_cards_spent_texts($order_id, $units = null)
{
    $lines = is_array($units) ? implode(', ', array_filter(array_map('intval', array_keys($units)))) : '';

    if (is_array($units) && ($lines === '')) {
        return array();
    }

    $cards = db_items(
        "SELECT code, amount, balance FROM gift_cards
        WHERE (order_id = '" . (int) $order_id . "') AND (balance < amount)" . (($lines !== '') ? " AND (order_item_id IN (" . $lines . "))" : '') . "
        ORDER BY order_item_id, quantity_number, id");

    return array_map(function ($card) {
        return array(
            'string' => 'The gift card {var:1} this order sold was used: {var:2} was spent from it, and that does not come back.',
            'vars'   => array(pg_gift_card_log_code($card['code']), pg_order_log_money((int) $card['amount'] - (int) $card['balance'])));
    }, is_array($cards) ? $cards : array());
}

/**
 * The same of orders the list has cancelled, where no box was read: one
 * sentence, before their money is returned.
 *
 * @param int[] $order_ids
 * @return string plain text, '' when no card they sold was used
 */
function pg_order_cancelled_cards_spent(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));
    $rows = $ids ? db_items(
        "SELECT orders.id, orders.order_number, SUM(gift_cards.amount - gift_cards.balance) AS spent
        FROM gift_cards INNER JOIN orders ON orders.id = gift_cards.order_id
        WHERE (orders.id IN (" . implode(', ', $ids) . ")) AND (gift_cards.balance < gift_cards.amount)
        GROUP BY orders.id, orders.order_number ORDER BY orders.id") : array();

    return pg_order_cancelled_cards_spent_text(is_array($rows) ? $rows : array());
}

/**
 * @param array $rows id, order_number, spent (base minor units)
 * @return string
 */
function pg_order_cancelled_cards_spent_text(array $rows)
{
    return $rows ? lang(array(
        'string' => 'Gift cards that order(s) {var:1} sold were already used: {var:2} was spent from them and does not come back. Take this into account before you return the money.',
        'vars'   => array('#' . implode(', #', array_map('pg_order_log_number', $rows)), pg_order_log_money(array_sum(array_column($rows, 'spent')))))) : '';
}

/**
 * What refunding the chosen lines would take back, before the press: a
 * sentence for each folder and the membership that change and for each gift
 * card that stops. Writes nothing.
 *
 * @param int   $order_id
 * @param array $source     erp_order_refund_lines()
 * @param array $quantities refund line id => quantity (erp_order_refund_amount())
 * @param bool  $recordable the box also offers to record a refund that went
 *                          out: a used card then refuses the one that would
 *                          be sent alone, and the texts are the recording's
 * @return array refusal (why the lines cannot be refunded, '' when they can),
 *               texts (plain text)
 */
function pg_order_refund_back_texts($order_id, $source, array $quantities, $recordable = false)
{
    $order_id = (int) $order_id;
    $units = pg_credit_points_erp_quantities($order_id, $source, $quantities);

    if (!$units) {
        $products = array_column(pg_credit_points_order_lines($order_id), 'product_id', 'order_item_id');
        $unmatched = (pg_return_erp_line_map($products, $source) === null) && pg_order_refund_gave($order_id);

        return array('refusal' => '', 'texts' => $unmatched
            ? array(lang('The invoice\'s lines do not match the order\'s own, so the folder access, membership days and gift cards the order gave stay.'))
            : array());
    }

    $cards = pg_order_refund_cards($order_id, $units);

    $refusal = ($cards['used'] !== null) ? pg_order_refund_card_used_text($cards['used']) : '';

    if (($refusal !== '') && !$recordable) {
        return array('refusal' => $refusal, 'texts' => array());
    }

    if ($refusal !== '') {
        $refusal = lang(array(
            'string' => 'Money was already taken from the gift card {var:1}, so these lines cannot be sent again. A refund of them that went out can be recorded.',
            'vars'   => array(pg_gift_card_log_code($cards['used']['code']))));
        $cards = pg_order_refund_cards($order_id, $units, true);
    }

    $order = db_item("SELECT id, user_id, contact_id, status, order_number" . (pg_schema_has('orders', 'type') ? ', type' : '') . " FROM orders WHERE id = '" . $order_id . "'");

    // Read as if the units were given back, as the refund reads them.
    pg_credit_points_units_asked($order_id, $units);

    try {
        $folders = pg_order_folder_access_back(
            pg_order_folder_access_return_lines(pg_order_folder_access_lines($order_id), $units),
            pg_order_rights_user_id($order));
        $membership = pg_order_membership_back($order_id, $units);
    } finally {
        pg_credit_points_units_asked($order_id, array());
    }

    $texts = array();

    foreach ($folders as $folder => $plan) {
        $name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $folder . "'");
        $texts[] = (($plan['action'] === 'delete') || ($plan['expiration_date'] < date('Y-m-d')))
            ? lang(array('string' => 'Access to the folder {var:1} ends now.', 'vars' => array($name)))
            : lang(array('string' => 'Access to the folder {var:1} ends on {var:2}, {var:3} day(s) earlier.',
                'vars' => array($name, prepare_form_data_for_output($plan['expiration_date'], 'date'), pg_order_refund_days_between($plan['expiration_date'], $plan['end']))));
    }

    if ($membership['action'] === 'close') {
        $texts[] = lang('The membership ends now.');
    } elseif ($membership['action'] === 'update') {
        $texts[] = lang(array('string' => 'The membership ends on {var:1}, {var:2} day(s) earlier.',
            'vars' => array(prepare_form_data_for_output($membership['expiration_date'], 'date'), pg_order_refund_days_between($membership['expiration_date'], $membership['end']))));
    } elseif ($membership['action'] === 'lifetime') {
        $texts[] = lang('The member has no end date, so no membership days are taken back.');
    }

    foreach ($cards['stop'] as $card) {
        $code = pg_gift_card_log_code($card['code']);
        $to = trim((string) $card['recipient_email_address']);
        $texts[] = ($to !== '')
            ? lang(array('string' => 'The gift card {var:1} for {var:2} stops working.', 'vars' => array($code, $to)))
            : lang(array('string' => 'The gift card {var:1} stops working.', 'vars' => array($code)));
    }

    foreach (($refusal !== '') ? pg_order_refund_cards_spent_texts($order_id, $units) : array() as $spent) {
        $texts[] = lang($spent);
    }

    return array('refusal' => $refusal, 'texts' => $texts);
}

/**
 * The calendar days between two dates, whatever the clock did meanwhile. Pure.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return int
 */
function pg_order_refund_days_between($from, $to)
{
    return (int) round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400);
}
