<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The online right of withdrawal (Directive 2011/83/EU, art. 11a): a buyer
 * states that they withdraw from an order, or from some pieces of it. One
 * order_withdrawals row is one statement, with its lines in
 * order_withdrawal_items. It is evidence: what the buyer stated is written
 * once, and it changes no order, stock or money by itself.
 *
 *   pg_withdrawal_exempt_reasons()  why a product has no right of withdrawal
 *   pg_withdrawal_line_exempt()     whether an order line has it, today
 *   pg_withdrawal_order_state()     what may be withdrawn from, until when
 *   pg_withdrawal_taken()           the pieces statements, returns and
 *                                   refunds hold
 *   pg_withdrawal_check()           a statement read and checked, unwritten
 *   pg_withdrawal_create()          a statement written with its lines
 *   pg_withdrawals_of_order()       the statements of an order
 *   pg_withdrawal_pieces_left()     its pieces that no return took up yet
 *   pg_withdrawal_settle()          a statement handled or refused, once
 *
 * The period is the legal one alone, never the shop's own longer one. Goods
 * that are sent read the day the buyer is shown
 * (pg_legal_withdrawal_of_order()); what is not sent, a service or a
 * download, counts from the day of the order. Only a recorded day closes a
 * line: where the delivery is unknown or estimated it stays open and staff
 * answer.
 *
 * Nothing here checks who asks or tells anybody: the caller proves the order
 * first, then sends the receipt. Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// The longest name, address and note, in characters.
define('PG_WITHDRAWAL_NAME_MAX', 150);
define('PG_WITHDRAWAL_EMAIL_MAX', 255);
define('PG_WITHDRAWAL_NOTE_MAX', 2000);

// The same statement sent again within these seconds is the first one.
define('PG_WITHDRAWAL_REPEAT_SECONDS', 60);

// Statements one order takes in an hour.
define('PG_WITHDRAWAL_AN_HOUR', 5);

/**
 * Whether the upgrade has added the tables and both columns (files land
 * before the upgrade runs).
 *
 * @return bool
 */
function pg_withdrawals_ready()
{
    return pg_schema_has('order_withdrawals') && pg_schema_has('order_withdrawal_items')
        && pg_schema_has('order_returns', 'withdrawal_id') && pg_schema_has('products', 'withdrawal_exempt');
}

/* ---------------------------------------------------------------------------
   The product's mark
   --------------------------------------------------------------------------- */

/**
 * Why a product carries no right of withdrawal: code => words. The codes are
 * what products.withdrawal_exempt holds (at most 16 characters); the list is
 * that of Directive 2011/83/EU, art. 16, whose letter stands beside each, in
 * words that hold in other countries too.
 *
 * @return array
 */
function pg_withdrawal_exempt_reasons()
{
    return array(
        'made_to_order'  => lang('Made to order or personalised'),                             // (c)
        'perishable'     => lang('Spoils or expires quickly'),                                 // (d)
        'sealed_hygiene' => lang('Sealed for health or hygiene'),                              // (e)
        'sealed_media'   => lang('Sealed recording or software'),                              // (i)
        'mixed'          => lang('Mixed with other goods after delivery, not separable'),      // (f)
        'dated'          => lang('Booked for a date: lodging, transport, catering, leisure'),  // (l)
        'digital'        => lang('Digital content that opens at once, with the buyer\'s consent'), // (m)
        'service_done'   => lang('Service carried out in full, begun with the buyer\'s consent'),  // (a)
        'urgent_repair'  => lang('Urgent repair or maintenance the buyer called for'),         // (h)
        'periodical'     => lang('Newspaper or magazine sold singly'),                         // (j)
        'market_price'   => lang('Price follows a financial market'),                          // (b)
        'later_drinks'   => lang('Alcoholic drinks delivered later at a price agreed now'),    // (g)
        'auction'        => lang('Sold at a public auction'),                                  // (k)
    );
}

/**
 * What a product's mark says, for its kind. "purchase" is no reason: it says
 * that a product whose amount the buyer types is bought all the same, so the
 * buyer has the right. On any other kind, which is a purchase anyway, it reads
 * as empty. Pure.
 *
 * @param mixed $mark           products.withdrawal_exempt
 * @param mixed $selection_type products.selection_type
 * @return string
 */
function pg_withdrawal_exempt_mark($mark, $selection_type)
{
    $mark = trim((string) $mark);

    return (($mark === 'purchase') && ((string) $selection_type !== 'donation')) ? '' : $mark;
}

/**
 * A typed or sent mark as products.withdrawal_exempt holds it. Pure.
 *
 * @param mixed $value
 * @param mixed $selection_type the kind of the product, which alone takes
 *                              "purchase" when it is "donation"
 * @return string|null a code, '' for none, null for a word that is neither
 */
function pg_withdrawal_exempt_code($value, $selection_type = '')
{
    if (($value !== null) && !is_scalar($value)) {
        return null;
    }

    $code = strtolower(trim((string) $value));

    if (($code === 'purchase') && ((string) $selection_type === 'donation')) {
        return $code;
    }

    return (($code === '') || array_key_exists($code, pg_withdrawal_exempt_reasons())) ? $code : null;
}

/**
 * What an empty mark says, by the kind of the product: a donation or a
 * payment on an account is not withdrawn from, a purchase is. Pure but for
 * lang().
 *
 * @param mixed $selection_type products.selection_type
 * @return string plain text
 */
function pg_withdrawal_exempt_none($selection_type)
{
    return ((string) $selection_type === 'donation') ? lang('A donation or a payment on an account: no withdrawal') : lang('The buyer has it');
}

/**
 * The options of the select "Right of withdrawal" on the product screen. The
 * two that follow the kind of the product carry what the screen's script needs
 * when another kind is chosen there.
 *
 * @param string $selected       products.withdrawal_exempt
 * @param string $selection_type products.selection_type
 * @return string HTML
 */
function pg_withdrawal_exempt_options($selected, $selection_type = '')
{
    $selected = (string) pg_withdrawal_exempt_code($selected, $selection_type);
    $typed = ($selection_type === 'donation');
    $options = '';

    foreach (pg_withdrawal_exempt_reasons() as $code => $words) {
        $options .= '<option value="' . h($code) . '"' . (($code === $selected) ? ' selected' : '') . '>' . h($words) . '</option>';
    }

    return '<option value=""' . (($selected === '') ? ' selected' : '') . ' data-pg-words="' . h(pg_withdrawal_exempt_none('')) . '" data-pg-words-donation="' . h(pg_withdrawal_exempt_none('donation')) . '">' . h(pg_withdrawal_exempt_none($selection_type)) . '</option>'
        . '<option value="purchase"' . (($selected === 'purchase') ? ' selected' : '') . ($typed ? '' : ' hidden disabled') . '>' . h(lang('It is a purchase: the buyer has it')) . '</option>'
        . '<optgroup label="' . h(lang('No right of withdrawal, because:')) . '">' . $options . '</optgroup>';
}

/**
 * What the shop must have obtained before a reason holds, for the two that
 * the directive ties to the buyer's consent: art. 16 (a) and (m).
 *
 * @return array code => sentence
 */
function pg_withdrawal_exempt_conditions()
{
    return array(
        'digital'      => lang('This holds only if the buyer expressly agreed, before the supply began, that it begins at once, and acknowledged that they lose the right of withdrawal by it. Keep a record of both.'),
        'service_done' => lang('This holds only once the service is carried out in full, and only if the buyer expressly agreed before it began that it begins within the withdrawal period, and acknowledged that they lose the right once it is done. Keep a record of both.'),
    );
}

/**
 * Why a line of an order carries no right of withdrawal: the mark its product
 * has at this moment, for orders already placed too, or that it is no
 * purchase. A donation and a payment on an account are one kind of product,
 * the one whose amount the buyer types, unless the shop marked it as a
 * purchase. A line whose product is gone has the right, as nothing can be read. Whatever says that a buyer has the right or
 * not asks here. Pure.
 *
 * @param array $line the line joined with its product (LEFT JOIN):
 *                    withdrawal_exempt, selection_type
 * @return string a code pg_withdrawal_line_reason() words, '' for the right
 */
function pg_withdrawal_line_exempt($line)
{
    $mark = trim((string) ($line['withdrawal_exempt'] ?? ''));

    if ($mark === 'purchase') {
        return '';
    }

    return (($mark === '') && (($line['selection_type'] ?? '') === 'donation')) ? 'no_purchase' : $mark;
}

/**
 * The words of pg_withdrawal_line_exempt(). "no_purchase" is none of
 * pg_withdrawal_exempt_reasons(): those are exceptions inside a purchase,
 * which a product is marked with. Pure but for lang().
 *
 * @param string $code
 * @return string plain text
 */
function pg_withdrawal_line_reason($code)
{
    return ($code === 'no_purchase') ? lang('A donation or a payment on an account, not a purchase') : (pg_withdrawal_exempt_reasons()[$code] ?? (string) $code);
}

/**
 * Whether goods an order sends carry the right of withdrawal today: a last
 * day is told only where they do.
 *
 * @param int $order_id
 * @return bool true before the update that adds the mark
 */
function pg_withdrawal_sent_goods_have_right($order_id)
{
    if (!pg_schema_has('products', 'withdrawal_exempt')) {
        return true;
    }

    $lines = (array) db_items(
        "SELECT order_items.id, products.withdrawal_exempt, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.ship_to_id > 0)" . pg_order_item_active_sql('order_items'));

    foreach ($lines as $line) {
        if (pg_withdrawal_line_exempt($line) === '') {
            return true;
        }
    }

    return !$lines;
}

/**
 * Whether a product stands in an order already placed, which a change of its
 * mark reaches.
 *
 * @param int $product_id
 * @return bool
 */
function pg_withdrawal_product_ordered($product_id)
{
    return ((int) $product_id > 0) && (bool) db_value(
        "SELECT 1
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.product_id = '" . (int) $product_id . "') AND (orders.status IN ('complete', 'exported'))
        LIMIT 1");
}

/* ---------------------------------------------------------------------------
   Statuses and sources
   --------------------------------------------------------------------------- */

/**
 * The statuses of a statement: received and waiting for staff, handled, or
 * refused with a reason the buyer is mailed. Pure.
 *
 * @return string[]
 */
function pg_withdrawal_statuses()
{
    return array('received', 'handled', 'refused');
}

/**
 * Where a statement came from: the signed link of an order mail, the order
 * number with its address, the signed-in owner, staff for the buyer, or the
 * API. Pure.
 *
 * @return string[]
 */
function pg_withdrawal_sources()
{
    return array('link', 'lookup', 'account', 'panel', 'api');
}

/**
 * Whether a statement keeps its pieces from being named again. A refused one
 * gives them back, as a refused return does. Pure.
 *
 * @param string $status
 * @return bool
 */
function pg_withdrawal_status_holds($status)
{
    return (string) $status !== 'refused';
}

/* ---------------------------------------------------------------------------
   What may be withdrawn from
   --------------------------------------------------------------------------- */

/**
 * Why an order takes no statement whatever the day is, '' when it may take
 * one. A sale at the counter is no distance contract, and an imported order
 * is withdrawn from where it was bought. Pure.
 *
 * @param array|null $order orders row: status, type
 * @return string a code of pg_withdrawal_refusal()
 */
function pg_withdrawal_order_problem($order)
{
    if (!is_array($order) || !$order) {
        return 'order_missing';
    }

    if ((string) $order['status'] === 'cancelled') {
        return 'cancelled';
    }

    if (!in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return 'not_placed';
    }

    if ((string) $order['type'] === 'local') {
        return 'counter';
    }

    return ((string) $order['type'] === 'marketplace') ? 'marketplace' : '';
}

/**
 * Whether the shop has a legal period to withdraw in. The setting that
 * switches the function on asks it, and so does every door: a shop whose
 * period is 0 has the function off, whatever the switch says.
 *
 * @return bool
 */
function pg_withdrawal_period_set()
{
    return pg_return_period_days_of(date('Y-m-d'))['legal'] !== '';
}

/**
 * What the last day of one line is read from: 'delivery' for goods sent to an
 * address, 'order' for what is not sent, 'unknown' for goods with no address,
 * as a shop with Shipping switched off sells them: nothing tells when they
 * were handed over. Pure.
 *
 * @param array $line        ship_to_id, and the product columns
 *                           pg_return_counter_goods() reads
 * @param bool  $shipping_on ECOMMERCE_SHIPPING
 * @return string
 */
function pg_withdrawal_line_counts_from($line, $shipping_on)
{
    if ((int) $line['ship_to_id'] > 0) {
        return 'delivery';
    }

    // A product that is gone tells nothing: with Shipping on, a line without
    // an address was one that is not sent.
    if ($shipping_on && !isset($line['shippable'])) {
        return 'order';
    }

    return pg_return_counter_goods($line, $shipping_on) ? 'unknown' : 'order';
}

/**
 * Until when one line may be withdrawn from. An estimated day is no day the
 * goods arrived on: it is told while it lies ahead, and closes nothing. Pure.
 *
 * @param string     $from      pg_withdrawal_line_counts_from()'s
 * @param string     $order_end the legal last day counted from the order's
 *                              day, '' when that day is unknown
 * @param array|null $delivery  pg_legal_withdrawal_of_order()'s, null when no
 *                              date is known
 * @param string     $today     Y-m-d
 * @return array until (Y-m-d, the last day included, '' while no day is
 *               known or an estimate has passed), estimated (bool), open
 *               (bool)
 */
function pg_withdrawal_line_period($from, $order_end, $delivery, $today)
{
    if (($from === 'delivery') && is_array($delivery)) {
        $estimated = !empty($delivery['estimated']);
        $open = !empty($delivery['open']);

        return array(
            'until'     => ($estimated && !$open) ? '' : (string) $delivery['deadline'],
            'estimated' => $estimated,
            'open'      => $estimated || $open,
        );
    }

    $until = ($from === 'order') ? (string) $order_end : '';

    return array(
        'until'     => $until,
        'estimated' => false,
        'open'      => ($until === '') || (strcmp((string) $today, $until) <= 0),
    );
}

/**
 * The pieces of each order line that are taken: by the statements that hold
 * theirs and by the return requests that hold goods. A return opened from a
 * statement is about the same pieces, so of the two the larger counts. So it
 * is with the pieces the order screen refunded by lines, which may have
 * answered a statement; only a return that paid money names others. A
 * statement its returns answered holds what they hold: one that is closed
 * with nothing sent gives its pieces back. Pure.
 *
 * @param array $statements rows: withdrawal_id, status, order_item_id,
 *                          quantity, staff_note ('' where returns answered it)
 * @param array $returns    rows: withdrawal_id (0 for a return of its own),
 *                          order_item_id, quantity, and what
 *                          pg_return_holds_goods() reads
 * @param array $refunds    pg_credit_points_lines_counted(): order line id =>
 *                          screen, paid
 * @return array order line id => pieces
 */
function pg_withdrawal_taken(array $statements, array $returns, array $refunds = array())
{
    $stated = array();
    $sent_back = array();
    $has_return = array_flip(array_map('intval', array_column($returns, 'withdrawal_id')));

    foreach ($statements as $row) {
        $by_returns = ((string) $row['status'] === 'handled') && ((string) ($row['staff_note'] ?? '') === '') && isset($has_return[(int) $row['withdrawal_id']]);

        if (pg_withdrawal_status_holds($row['status']) && !$by_returns) {
            $stated[(int) $row['order_item_id']][(int) $row['withdrawal_id']] = (int) $row['quantity'];
        }
    }

    foreach ($returns as $row) {
        if (pg_return_holds_goods($row)) {
            $of = &$sent_back[(int) $row['order_item_id']][(int) $row['withdrawal_id']];
            $of = (int) $of + (int) $row['quantity'];
            unset($of);
        }
    }

    $taken = array();

    foreach (array_keys($stated + $sent_back) as $item_id) {
        $by_statement = $stated[$item_id] ?? array();
        $by_return = $sent_back[$item_id] ?? array();
        $taken[$item_id] = 0;

        foreach (array_keys($by_statement + $by_return) as $withdrawal_id) {
            $taken[$item_id] += max($by_statement[$withdrawal_id] ?? 0, $by_return[$withdrawal_id] ?? 0);
        }
    }

    foreach ($refunds as $item_id => $by_way) {
        if ((int) ($by_way['screen'] ?? 0) > 0) {
            $taken[$item_id] = max($taken[$item_id] ?? 0, (int) $by_way['screen'] + (int) ($by_way['paid'] ?? 0));
        }
    }

    return $taken;
}

/**
 * The order as a whole, from its lines: open while one line has pieces that
 * can be named, until the latest of those lines' days ('' while one of them
 * has none). It has ended only where no line's period runs any more: one that
 * is taken while it runs leaves nothing to name. Pure.
 *
 * @param array $lines pg_withdrawal_order_state()'s
 * @return array open, code ('' or why not), until, estimated
 */
function pg_withdrawal_state_of_lines(array $lines)
{
    $state = array('open' => false, 'code' => 'nothing_left', 'until' => '', 'estimated' => false);
    $ended = '';
    $dateless = false;
    $exempt = 0;
    $runs = false;

    foreach ($lines as $line) {
        $exempt += ($line['exempt'] !== '') ? 1 : 0;
        $runs = $runs || (($line['exempt'] === '') && $line['open']);

        if ($line['can'] > 0) {
            $state['open'] = true;
            $dateless = $dateless || ($line['until'] === '');
            $state['estimated'] = $state['estimated'] || $line['estimated'];
            $state['until'] = max($state['until'], $line['until']);
        } elseif (($line['exempt'] === '') && !$line['open']) {
            $ended = max($ended, $line['until']);
        }
    }

    if ($state['open']) {
        $state['code'] = '';
        $state['until'] = $dateless ? '' : $state['until'];
    } elseif (($ended !== '') && !$runs) {
        $state['code'] = 'ended';
        $state['until'] = $ended;
    } elseif ($lines && ($exempt === count($lines))) {
        $state['code'] = 'exempt';
    }

    return $state;
}

/**
 * What an order may be withdrawn from now.
 *
 * @param int    $order_id
 * @param string $today Y-m-d, '' for the site's day
 * @return array open (bool), code ('' or a code of pg_withdrawal_refusal()),
 *               until (the last day, '' while it is not known), estimated
 *               (bool), lines: order line id => id, ship_to_id, product_id,
 *               name, code (the SKU), quantity, taken, left, exempt (a code
 *               of pg_withdrawal_line_exempt() or ''), until, estimated,
 *               open (its period runs), can (the pieces that can be named)
 */
function pg_withdrawal_order_state($order_id, $today = '')
{
    $order_id = (int) $order_id;
    $state = array('open' => false, 'code' => 'not_ready', 'until' => '', 'estimated' => false, 'lines' => array());

    if (!pg_withdrawals_ready()) {
        return $state;
    }

    $order = ($order_id > 0) ? db_item("SELECT id, status, type, order_date FROM orders WHERE id = '" . $order_id . "'") : null;
    $state['code'] = pg_withdrawal_order_problem($order);

    if ($state['code'] !== '') {
        return $state;
    }

    $today = (pg_return_date($today) !== '') ? $today : date('Y-m-d');

    if (!pg_withdrawal_period_set()) {
        $state['code'] = 'no_period';

        return $state;
    }

    $order_end = ((int) $order['order_date'] > 0) ? pg_return_period_days_of(date('Y-m-d', (int) $order['order_date']))['legal'] : '';
    $shipping_on = defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true);
    $columns = array('shippable', 'selection_type');

    foreach (pg_return_counter_no_goods_columns() as $column) {
        if (pg_schema_has('products', $column)) {
            $columns[] = $column;
        }
    }

    $rows = (array) db_items(
        "SELECT
            order_items.id,
            order_items.ship_to_id,
            order_items.product_id,
            order_items.product_name,
            order_items.quantity,
            " . pg_order_line_title_sql() . " AS title,
            products.withdrawal_exempt,
            products." . implode(', products.', $columns) . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql('order_items') . "
        ORDER BY order_items.id");

    $taken = pg_withdrawal_taken_of_order($order_id);
    $sent = array_filter(array_column($rows, 'ship_to_id'));
    $delivery = $sent ? pg_legal_withdrawal_of_order($order_id, $today) : null;

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $name = trim((string) $row['title']);
        $line_taken = $taken[$id] ?? 0;
        $left = max(0, (int) $row['quantity'] - $line_taken);
        $exempt = pg_withdrawal_line_exempt($row);
        $period = pg_withdrawal_line_period(pg_withdrawal_line_counts_from($row, $shipping_on), $order_end, $delivery, $today);

        $state['lines'][$id] = array(
            'id'         => $id,
            'ship_to_id' => (int) $row['ship_to_id'],
            'product_id' => (int) $row['product_id'],
            'name'       => ($name !== '') ? $name : (string) $row['product_name'],
            'code'       => (string) $row['product_name'],
            'quantity'   => (int) $row['quantity'],
            'taken'      => $line_taken,
            'left'       => $left,
            'exempt'     => $exempt,
            'can'        => (($exempt === '') && $period['open']) ? $left : 0,
        ) + $period;
    }

    return array_merge($state, pg_withdrawal_state_of_lines($state['lines']));
}

/**
 * pg_withdrawal_taken() of an order as it is stored.
 *
 * @param int  $order_id
 * @param bool $with_refunds false leaves out the pieces the order screen
 *                           refunded by lines, for a caller that counts them
 *                           itself (pg_return_held())
 * @param int  $except       a statement whose own pieces are left out: a
 *                           return is being opened from it, and only what its
 *                           returns took already counts
 * @return array order line id => pieces
 */
function pg_withdrawal_taken_of_order($order_id, $with_refunds = true, $except = 0)
{
    if (((int) $order_id <= 0) || !pg_withdrawals_ready()) {
        return array();
    }

    return pg_withdrawal_taken(
        (array) db_items(
            "SELECT
                order_withdrawal_items.withdrawal_id,
                order_withdrawal_items.order_item_id,
                order_withdrawal_items.quantity,
                order_withdrawals.status,
                order_withdrawals.staff_note
            FROM order_withdrawals
            INNER JOIN order_withdrawal_items ON order_withdrawal_items.withdrawal_id = order_withdrawals.id
            WHERE (order_withdrawals.order_id = '" . (int) $order_id . "')" . (((int) $except > 0) ? " AND (order_withdrawals.id != '" . (int) $except . "')" : "")),
        (array) db_items(
            "SELECT
                order_returns.withdrawal_id,
                order_returns.status,
                order_returns.shipped_at,
                order_returns.received_at,
                order_returns.refunded_at,
                order_return_items.order_item_id,
                order_return_items.quantity
            FROM order_returns
            INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
            WHERE order_returns.order_id = '" . (int) $order_id . "'"),
        $with_refunds ? pg_credit_points_lines_counted($order_id) : array());
}

/* ---------------------------------------------------------------------------
   A statement
   --------------------------------------------------------------------------- */

/**
 * The sentence of a refusal.
 *
 * @param string $code
 * @param array  $vars what the sentence names
 * @return string
 */
function pg_withdrawal_refusal($code, array $vars = array())
{
    switch ($code) {
        case 'not_ready':
            return lang('The database has to be updated first.');

        case 'order_missing':
            return lang('The order could not be found.');

        case 'cancelled':
            return lang('This order is cancelled, so there is nothing left to withdraw from.');

        case 'not_placed':
            return lang('This order was not completed, so there is no contract to withdraw from.');

        case 'counter':
            return lang('An order bought at the counter cannot be withdrawn from online. Please contact us.');

        case 'marketplace':
            return lang('This order was placed at a marketplace. Withdraw from it there.');

        case 'no_period':
            return lang('No legal return period is set for this shop.');

        case 'ended':
            return lang('The period for withdrawing from this order has ended.');

        case 'exempt':
            return lang('Nothing in this order carries a right of withdrawal.');

        case 'nothing_left':
            return lang('There is nothing left in this order to withdraw from.');

        case 'name':
            return lang('Please enter your name.');

        case 'name_long':
            return lang(array('string' => 'The name is longer than {var:1} characters.', 'vars' => array(PG_WITHDRAWAL_NAME_MAX)));

        case 'email':
            return lang('Please enter a valid e-mail address, so that we can send you the confirmation.');

        case 'note_long':
            return lang(array('string' => 'The note is longer than {var:1} characters.', 'vars' => array(PG_WITHDRAWAL_NOTE_MAX)));

        case 'lines':
            return lang('Choose what you withdraw from.');

        case 'line_missing':
            return lang('An item is not part of this order.');

        case 'line_number':
            return lang(array('string' => '{var:1}: enter the number of pieces as a whole number.', 'vars' => $vars));

        case 'line_exempt':
            return lang(array('string' => 'No right of withdrawal for {var:1}: {var:2}.', 'vars' => $vars));

        case 'line_ended':
            return lang(array('string' => '{var:1}: the period for withdrawing has ended.', 'vars' => $vars));

        case 'line_left':
            return lang(array('string' => '{var:1}: at most {var:2} can be withdrawn from.', 'vars' => $vars));

        case 'often':
            return lang('Too many statements were made for this order in the last hour. Please try again later.');

        case 'busy':
            return lang('Another request is being saved for this order. Try again in a moment.');
    }

    return lang('The statement could not be saved. Please try again.');
}

/**
 * What a buyer typed or a caller sent, as a statement holds it. The text that
 * is too long stays whole here: it is refused, never cut, as the statement is
 * evidence. Pure.
 *
 * @param array $input name, email, whole, lines (order line id => pieces),
 *                     note
 * @return array name, email, whole (bool), lines (the array as given), note
 */
function pg_withdrawal_input(array $input)
{
    $text = function ($name, $one_line) use ($input) {
        $value = (isset($input[$name]) && is_scalar($input[$name])) ? pg_return_text((string) $input[$name], 100000) : '';

        return $one_line ? trim((string) preg_replace('/\s+/u', ' ', $value)) : $value;
    };

    return array(
        'name'  => $text('name', true),
        'email' => pg_email_one_spelling($text('email', true)),
        'whole' => !empty($input['whole']),
        'lines' => (isset($input['lines']) && is_array($input['lines'])) ? $input['lines'] : array(),
        'note'  => $text('note', false),
    );
}

/**
 * The problem of the name, the address or the note. Pure.
 *
 * @param array $statement pg_withdrawal_input()'s
 * @return array code ('' when they are fine), field
 */
function pg_withdrawal_words_problem($statement)
{
    if ($statement['name'] === '') {
        return array('code' => 'name', 'field' => 'name');
    }

    if (mb_strlen($statement['name']) > PG_WITHDRAWAL_NAME_MAX) {
        return array('code' => 'name_long', 'field' => 'name');
    }

    if ((mb_strlen($statement['email']) > PG_WITHDRAWAL_EMAIL_MAX) || !validate_email_address($statement['email'])) {
        return array('code' => 'email', 'field' => 'email');
    }

    if (mb_strlen($statement['note']) > PG_WITHDRAWAL_NOTE_MAX) {
        return array('code' => 'note_long', 'field' => 'note');
    }

    return array('code' => '', 'field' => '');
}

/**
 * The pieces a statement names, read from the boxes: 0 and an empty box name
 * nothing. Pure.
 *
 * @param array $boxes order line id => typed or sent number
 * @return array lines (order line id => pieces, by id), wrong (the ids whose
 *               number cannot be read)
 */
function pg_withdrawal_line_numbers(array $boxes)
{
    $read = array('lines' => array(), 'wrong' => array());

    foreach ($boxes as $id => $value) {
        $value = is_string($value) ? trim($value) : $value;

        if ($value === '') {
            continue;
        }

        if (!(is_int($value) && ($value >= 0)) && !(is_string($value) && (preg_match('/^\d{1,9}\z/', $value) === 1))) {
            $read['wrong'][] = (int) $id;
        } elseif ((int) $value > 0) {
            $read['lines'][(int) $id] = (int) $value;
        }
    }

    ksort($read['lines']);

    return $read;
}

/**
 * The lines a statement is about, against what the order has left. The whole
 * order is every piece that can still be named. Pure.
 *
 * @param array $statement pg_withdrawal_input()'s
 * @param array $lines     pg_withdrawal_order_state()'s
 * @return array code ('' when they can be stated), vars, lines (order line id
 *               => pieces)
 */
function pg_withdrawal_check_lines($statement, array $lines)
{
    $refuse = function ($code, $vars = array()) {
        return array('code' => $code, 'vars' => $vars, 'lines' => array());
    };

    if ($statement['whole']) {
        $all = array_filter(array_map(function ($line) {
            return $line['can'];
        }, $lines));

        return $all ? array('code' => '', 'vars' => array(), 'lines' => $all) : $refuse('nothing_left');
    }

    $asked = pg_withdrawal_line_numbers($statement['lines']);

    foreach ($asked['wrong'] as $id) {
        return isset($lines[$id]) ? $refuse('line_number', array($lines[$id]['name'])) : $refuse('line_missing');
    }

    foreach ($asked['lines'] as $id => $quantity) {
        if (!isset($lines[$id])) {
            return $refuse('line_missing');
        }

        $line = $lines[$id];

        if ($line['exempt'] !== '') {
            return $refuse('line_exempt', array($line['name'], pg_withdrawal_line_reason($line['exempt'])));
        }

        if (!$line['open']) {
            return $refuse('line_ended', array($line['name']));
        }

        if ($quantity > $line['can']) {
            return $refuse('line_left', array($line['name'], $line['can']));
        }
    }

    return $asked['lines'] ? array('code' => '', 'vars' => array(), 'lines' => $asked['lines']) : $refuse('lines');
}

/**
 * The statement a new one repeats: the same words and the same pieces within
 * PG_WITHDRAWAL_REPEAT_SECONDS, as a double click or a page sent again gives.
 * Pure.
 *
 * @param array $recent    statements of the order: id, name, email, whole,
 *                         note, submitted_at, lines (order line id => pieces)
 * @param array $statement pg_withdrawal_input()'s
 * @param int   $now
 * @return int its id, 0 when it repeats none
 */
function pg_withdrawal_repeat_of(array $recent, $statement, $now)
{
    $asked = pg_withdrawal_line_numbers($statement['lines'])['lines'];

    foreach ($recent as $row) {
        $age = (int) $now - (int) $row['submitted_at'];

        if (($age < 0) || ($age > PG_WITHDRAWAL_REPEAT_SECONDS) || ($statement['whole'] !== ((int) $row['whole'] === 1))) {
            continue;
        }

        foreach (array('name', 'email', 'note') as $field) {
            if ((string) $row[$field] !== $statement[$field]) {
                continue 2;
            }
        }

        $held = array_map('intval', (array) $row['lines']);
        ksort($held);

        // The first one took every piece, so what "the whole order" is has
        // changed since; the word itself is what repeats.
        if ($statement['whole'] || ($held === $asked)) {
            return (int) $row['id'];
        }
    }

    return 0;
}

/**
 * A statement read and checked, nothing written: the page's first step and a
 * dry run ask it, and pg_withdrawal_create() before it writes.
 *
 * @param int   $order_id
 * @param array $input pg_withdrawal_input()'s
 * @param int   $now   0 for the present
 * @return array ok, code, error, field (name, email, note, lines or ''),
 *               statement (pg_withdrawal_input()'s answer), lines (order line
 *               id => pieces), repeat (the id of the statement this repeats,
 *               0 for none), state (pg_withdrawal_order_state()'s, null when
 *               it was not read)
 */
function pg_withdrawal_check($order_id, array $input, $now = 0)
{
    $now = ((int) $now > 0) ? (int) $now : time();
    $result = array('ok' => false, 'code' => '', 'error' => '', 'field' => '', 'statement' => pg_withdrawal_input($input), 'lines' => array(), 'repeat' => 0, 'state' => null);

    $refuse = function ($code, $field = '', $vars = array()) use (&$result) {
        return array_merge($result, array('code' => $code, 'error' => pg_withdrawal_refusal($code, $vars), 'field' => $field));
    };

    if (!pg_withdrawals_ready()) {
        return $refuse('not_ready');
    }

    $words = pg_withdrawal_words_problem($result['statement']);

    if ($words['code'] !== '') {
        return $refuse($words['code'], $words['field']);
    }

    // Before the state: the first one may have taken every piece.
    $hour = pg_withdrawals_of_order($order_id, $now - 3600);
    $result['repeat'] = pg_withdrawal_repeat_of($hour, $result['statement'], $now);

    if ($result['repeat'] > 0) {
        return array_merge($result, array('ok' => true, 'lines' => $hour[$result['repeat']]['lines']));
    }

    $result['state'] = pg_withdrawal_order_state($order_id, date('Y-m-d', $now));

    if (!$result['state']['open']) {
        return $refuse($result['state']['code']);
    }

    if (count($hour) >= PG_WITHDRAWAL_AN_HOUR) {
        return $refuse('often');
    }

    $checked = pg_withdrawal_check_lines($result['statement'], $result['state']['lines']);

    if ($checked['code'] !== '') {
        return $refuse($checked['code'], 'lines', $checked['vars']);
    }

    return array_merge($result, array('ok' => true, 'lines' => $checked['lines']));
}

/**
 * Writes a statement and its lines, both or neither. Two requests of one
 * moment, a return request among them, wait for each other on the lock of the
 * order's returns, so no piece is taken twice.
 *
 * @param int   $order_id
 * @param array $input   pg_withdrawal_input()'s
 * @param array $options source (pg_withdrawal_sources()), user_id (the
 *                       signed-in buyer, 0 for none), language (the one the
 *                       buyer read), time (unix, for the tests)
 * @return array pg_withdrawal_check()'s, with id (the statement, also of one
 *               that is repeated)
 */
function pg_withdrawal_create($order_id, array $input, array $options = array())
{
    $order_id = (int) $order_id;
    $now = !empty($options['time']) ? (int) $options['time'] : time();
    $failed = function ($code) use ($input) {
        return array('ok' => false, 'code' => $code, 'error' => pg_withdrawal_refusal($code), 'field' => '', 'statement' => pg_withdrawal_input($input), 'lines' => array(), 'repeat' => 0, 'state' => null, 'id' => 0);
    };

    if (!pg_withdrawals_ready()) {
        return $failed('not_ready');
    }

    $lock = pg_return_lock_name($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $failed('busy');
    }

    try {
        $checked = pg_withdrawal_check($order_id, $input, $now);

        if (!$checked['ok'] || ($checked['repeat'] > 0)) {
            return $checked + array('id' => $checked['repeat']);
        }

        $id = pg_withdrawal_write($order_id, $checked['statement'], $checked['lines'], $options, $now);

        return ($id > 0) ? ($checked + array('id' => $id)) : $failed('failed');
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * The rows of pg_withdrawal_create(), in one transaction. Both tables are
 * InnoDB; a statement that fails takes the other back with it.
 *
 * @param int   $order_id
 * @param array $statement pg_withdrawal_input()'s
 * @param array $lines     order line id => pieces, at least one
 * @param array $options   pg_withdrawal_create()'s
 * @param int   $now
 * @return int the statement's id, 0 when nothing was written
 */
function pg_withdrawal_write($order_id, $statement, array $lines, array $options, $now)
{
    if (!$lines || !db_q("START TRANSACTION")) {
        return 0;
    }

    $source = (string) ($options['source'] ?? '');

    $written = db_q(
        "INSERT INTO order_withdrawals (order_id, user_id, name, email, whole, note, source, language, status, submitted_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'received', ?, ?)",
        array(
            (int) $order_id,
            max(0, (int) ($options['user_id'] ?? 0)),
            $statement['name'],
            $statement['email'],
            $statement['whole'] ? 1 : 0,
            $statement['note'],
            in_array($source, pg_withdrawal_sources(), true) ? $source : '',
            substr((string) ($options['language'] ?? ''), 0, 16),
            (int) $now,
            (int) $now));

    $id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($id > 0) {
        $values = array();

        foreach ($lines as $item_id => $quantity) {
            array_push($values, $id, (int) $item_id, (int) $quantity);
        }

        $written = db_q(
            "INSERT INTO order_withdrawal_items (withdrawal_id, order_item_id, quantity)
            VALUES " . implode(', ', array_fill(0, count($lines), '(?, ?, ?)')),
            $values);

        if ($written && db_q("COMMIT")) {
            return $id;
        }
    }

    db_q("ROLLBACK");

    return 0;
}

/* ---------------------------------------------------------------------------
   Reading and removing
   --------------------------------------------------------------------------- */

/**
 * The statements of an order, the newest first.
 *
 * @param int $order_id
 * @param int $since    only those made after this moment, 0 for all
 * @return array id => the order_withdrawals row, with lines (order line id =>
 *               pieces)
 */
function pg_withdrawals_of_order($order_id, $since = 0)
{
    if (((int) $order_id <= 0) || !pg_withdrawals_ready()) {
        return array();
    }

    return _pg_withdrawals_read("(order_withdrawals.order_id = '" . (int) $order_id . "')"
        . (((int) $since > 0) ? " AND (order_withdrawals.submitted_at > '" . (int) $since . "')" : ""));
}

/**
 * One statement.
 *
 * @param int $id
 * @return array|null as pg_withdrawals_of_order() gives it
 */
function pg_withdrawal_load($id)
{
    if (((int) $id <= 0) || !pg_withdrawals_ready()) {
        return null;
    }

    return _pg_withdrawals_read("(order_withdrawals.id = '" . (int) $id . "')")[(int) $id] ?? null;
}

/**
 * @param string $where over order_withdrawals, escaped
 * @return array pg_withdrawals_of_order()'s
 */
function _pg_withdrawals_read($where)
{
    $statements = array();

    foreach ((array) db_items("SELECT * FROM order_withdrawals WHERE " . $where . " ORDER BY id DESC") as $row) {
        $statements[(int) $row['id']] = $row + array('lines' => array());
    }

    if ($statements) {
        foreach ((array) db_items("SELECT withdrawal_id, order_item_id, quantity FROM order_withdrawal_items WHERE withdrawal_id IN (" . implode(', ', array_keys($statements)) . ") ORDER BY order_item_id") as $row) {
            $statements[(int) $row['withdrawal_id']]['lines'][(int) $row['order_item_id']] = (int) $row['quantity'];
        }
    }

    return $statements;
}

/**
 * How a statement stands to the period of the lines it names, for staff: late
 * is told only where a recorded day says so, estimated where the delivery is
 * still a guess and nobody can tell. Read anew each time, as an arrival may
 * be recorded after the statement.
 *
 * @param array $withdrawal pg_withdrawal_load()'s
 * @return array until (the latest last day of its lines, '' when unknown),
 *               estimated (bool), late (bool)
 */
function pg_withdrawal_timing($withdrawal)
{
    $state = pg_withdrawal_order_state((int) $withdrawal['order_id'], date('Y-m-d', (int) $withdrawal['submitted_at']));

    return pg_withdrawal_timing_of_lines(array_intersect_key($state['lines'], (array) $withdrawal['lines']));
}

/**
 * pg_withdrawal_timing() of lines read for the day of the statement. Pure.
 *
 * @param array $lines pg_withdrawal_order_state()'s
 * @return array until, estimated, late
 */
function pg_withdrawal_timing_of_lines(array $lines)
{
    $timing = array('until' => '', 'estimated' => false, 'late' => false);
    $known = (bool) $lines;

    foreach ($lines as $line) {
        $timing['estimated'] = $timing['estimated'] || $line['estimated'];
        $timing['late'] = $timing['late'] || !$line['open'];
        $known = $known && ($line['until'] !== '');
        $timing['until'] = max($timing['until'], $line['until']);
    }

    $timing['until'] = $known ? $timing['until'] : '';

    return $timing;
}

/**
 * The returns opened from the statements of an order.
 *
 * @param int $order_id
 * @return array statement id => return ids, the oldest first
 */
function pg_withdrawal_returns_of_order($order_id)
{
    $returns = array();

    if (((int) $order_id > 0) && pg_withdrawals_ready()) {
        foreach ((array) db_items("SELECT id, withdrawal_id FROM order_returns WHERE (order_id = '" . (int) $order_id . "') AND (withdrawal_id > 0) ORDER BY id") as $row) {
            $returns[(int) $row['withdrawal_id']][] = (int) $row['id'];
        }
    }

    return $returns;
}

/**
 * The pieces of a statement waiting for staff that no return opened from it
 * holds. A statement that was handled or refused has none, so no return is
 * opened from it any more.
 *
 * @param int $id
 * @return array order line id => pieces, 0 for a line whose return is open
 */
function pg_withdrawal_pieces_left($id)
{
    $statement = pg_withdrawal_load($id);

    if (!$statement || ((string) $statement['status'] !== 'received')) {
        return array();
    }

    return _pg_withdrawal_lines_less_returned($statement);
}

/**
 * The pieces a statement names, less those a return opened from it holds.
 *
 * @param array $statement pg_withdrawal_load()
 * @return array order line id => pieces
 */
function _pg_withdrawal_lines_less_returned(array $statement)
{
    $left = $statement['lines'];

    foreach ((array) db_items(
        "SELECT order_returns.status, order_returns.shipped_at, order_returns.received_at, order_returns.refunded_at,
            order_return_items.order_item_id, order_return_items.quantity
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE order_returns.withdrawal_id = '" . (int) $statement['id'] . "' AND order_returns.order_id = '" . (int) $statement['order_id'] . "'") as $row) {
        if (isset($left[(int) $row['order_item_id']]) && pg_return_holds_goods($row)) {
            $left[(int) $row['order_item_id']] = max(0, $left[(int) $row['order_item_id']] - (int) $row['quantity']);
        }
    }

    return $left;
}

/**
 * The lines a return opened from a statement may take: at most the pieces the
 * statement names and no return of it holds, without those that never left
 * the shop. Of a line sent in part the pieces that stayed are the ones
 * withdrawn first, by the earliest statement; a line nobody recorded the
 * sending of (sent null) is not cut.
 *
 * @param array $lines pg_return_order_lines()'s, read without the statement
 * @param int   $id
 * @return array the same lines, returnable cut, with unsent (the pieces of
 *               the statement that were not sent)
 */
function pg_withdrawal_return_lines(array $lines, $id)
{
    $left = pg_withdrawal_pieces_left($id);
    $before = array();

    if ($left && array_filter($lines, function ($line) { return isset($line['sent']) && ((int) $line['sent'] < (int) $line['quantity']); })) {
        foreach (pg_withdrawals_of_order(pg_withdrawal_load($id)['order_id']) as $other_id => $other) {
            if (($other_id < (int) $id) && ((string) $other['status'] !== 'refused')) {
                foreach (_pg_withdrawal_lines_less_returned($other) as $item_id => $pieces) {
                    $before[$item_id] = ($before[$item_id] ?? 0) + $pieces;
                }
            }
        }
    }

    foreach ($lines as $item_id => $line) {
        $stated = $left[$item_id] ?? 0;
        $unsent = isset($line['sent']) ? min($stated, max(0, (int) $line['quantity'] - (int) $line['sent'] - ($before[$item_id] ?? 0))) : 0;
        $lines[$item_id]['unsent'] = $unsent;
        $lines[$item_id]['returnable'] = min((int) $line['returnable'], $stated - $unsent);
    }

    return $lines;
}

/**
 * Takes a statement that waits for staff to its end, once: of two people who
 * answer it at one moment the second changes nothing.
 *
 * @param int    $id
 * @param string $status  handled or refused
 * @param int    $user_id who answers, 0 for nobody
 * @param string $note    staff's words
 * @param int    $now
 * @return bool this call answered it
 */
function pg_withdrawal_settle($id, $status, $user_id, $note, $now)
{
    if (!in_array((string) $status, array('handled', 'refused'), true)) {
        return false;
    }

    return (bool) db_q(
        "UPDATE order_withdrawals SET status = ?, handled_at = ?, handled_by = ?, staff_note = ?, updated_at = ? WHERE (id = ?) AND (status = 'received')",
        array((string) $status, (int) $now, max(0, (int) $user_id), (string) $note, (int) $now, (int) $id))
        && ((int) mysqli_affected_rows(db::$con) === 1);
}

/**
 * Takes an answer back, while it is still the one that was read.
 *
 * @param int    $id
 * @param string $note the note of that answer
 * @param int    $now
 * @return bool false when the statement was changed in the meantime
 */
function pg_withdrawal_wait_again($id, $note, $now)
{
    return (bool) db_q(
        "UPDATE order_withdrawals SET status = 'received', handled_at = 0, handled_by = 0, staff_note = '', updated_at = ? WHERE (id = ?) AND (status = 'handled') AND (staff_note = ?)",
        array((int) $now, (int) $id, (string) $note))
        && ((int) mysqli_affected_rows(db::$con) === 1);
}

/**
 * Removes the statements of an order that is deleted, with their lines: they
 * hold the buyer's name and address and name its order lines by id.
 *
 * @param int $order_id
 */
function pg_withdrawals_delete_for_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_schema_has('order_withdrawals') || !pg_schema_has('order_withdrawal_items')) {
        return;
    }

    db("DELETE order_withdrawal_items
        FROM order_withdrawal_items
        INNER JOIN order_withdrawals ON order_withdrawals.id = order_withdrawal_items.withdrawal_id
        WHERE order_withdrawals.order_id = '" . (int) $order_id . "'");

    db("DELETE FROM order_withdrawals WHERE order_id = '" . (int) $order_id . "'");
}
