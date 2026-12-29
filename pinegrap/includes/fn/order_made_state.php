<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How the ticket behind a form record stands: a record an order line made
 * (forms.made_by_order_item_id) is no attendee any more once its order is
 * cancelled or its place was given back. The state is read from the order,
 * never written on the record, so an order restored or a return undone
 * brings the record back by itself. pg_order_made_states() answers it for
 * one record and for many alike; the SQL conditions below are built from it.
 *
 * Given back means what it means at the door (event_tickets.php): the units
 * of refunded returns and of the order screen's refunds by lines. An amount
 * refunded without lines, a return still open and an unpaid order change
 * nothing. A record without the link has no state.
 *
 * Loaded where it is used, not by functions.php.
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
 * The states a record can have, by the code the filters and the API use,
 * each with its words and the tone of its pill.
 *
 * @return array code => array(words, tone)
 */
function pg_order_made_state_list()
{
    return array(
        'order_cancelled'   => array(lang('Order cancelled'), 'rose'),
        'given_back'        => array(lang('Ticket given back'), 'rose'),
        'partly_given_back' => array(lang('Partly given back'), 'amber'),
    );
}

/**
 * Whether an order made any record of these forms; the filters are offered
 * and the lists read further only then. False before the upgrade.
 *
 * @param array $page_ids the forms' pages, empty for every form
 * @return bool
 */
function pg_order_made_state_used(array $page_ids = array())
{
    if (!pg_schema_has('forms', 'made_by_order_item_id')) {
        return false;
    }

    return (bool) db_value("SELECT 1 FROM forms WHERE forms.made_by_order_item_id > 0" . pg_order_made_state_pages_sql($page_ids) . " LIMIT 1");
}

/**
 * The condition that keeps a read to some forms. Pure.
 *
 * @param array $page_ids
 * @return string '' for every form
 */
function pg_order_made_state_pages_sql(array $page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', $page_ids))));

    return $page_ids ? ' AND forms.page_id IN (' . implode(', ', $page_ids) . ')' : '';
}

/**
 * How each record of one order line stands. A cancelled order and a line
 * given back whole hold for all its records. Of a line given back in part,
 * the units that came back are known from their void tickets, else from the
 * pieces its refunded returns name, and the line's n-th record is its n-th
 * unit's while there are as many records as units. Where that cannot be
 * told, or one record stands for several places, the records stay and say how
 * many places came back. Pure.
 *
 * @param array $line  cancelled (bool), quantity, back (units given back)
 * @param int[] $forms the line's records, in the order they were made
 * @param int[] $void  the units whose ticket is void
 * @param int[] $named the units its refunded returns name
 * @return array form id => state, '' for a ticket that stands
 */
function pg_order_made_line_states(array $line, array $forms, array $void = array(), array $named = array())
{
    $quantity = (int) $line['quantity'];
    $back = (int) $line['back'];

    if (!empty($line['cancelled'])) {
        return array_fill_keys($forms, 'order_cancelled');
    }

    if ($back <= 0) {
        return array_fill_keys($forms, '');
    }

    if ($back >= $quantity) {
        return array_fill_keys($forms, 'given_back');
    }

    $units = pg_order_line_units_back($quantity, $back, $void, $named);

    if (!$units || (count($forms) !== $quantity)) {
        return array_fill_keys($forms, 'partly_given_back');
    }

    $states = array();

    foreach (array_values($forms) as $index => $form_id) {
        $states[$form_id] = in_array($index + 1, $units, true) ? 'given_back' : '';
    }

    return $states;
}

/**
 * Which units of a line were given back: all of them, those of its void
 * tickets, else those its refunded returns name. Pure.
 *
 * @param int   $quantity the line's units
 * @param int   $back     how many of them came back
 * @param int[] $void     the units whose ticket is void
 * @param int[] $named    the units its refunded returns name
 * @return int[] empty when none came back, and when it cannot be told which
 */
function pg_order_line_units_back($quantity, $back, array $void = array(), array $named = array())
{
    if ($back <= 0) {
        return array();
    }

    if ($back >= $quantity) {
        return ($quantity > 0) ? range(1, (int) $quantity) : array();
    }

    return (count($void) === $back) ? $void : ((count($named) === $back) ? $named : array());
}

/**
 * The units given back on the lines of some orders, so that the answers of a
 * guest who no longer comes, or of a cup that came back, are told from the
 * others'. A cancelled order says so itself and is left out.
 *
 * @param array $order_ids
 * @return array order item id => array(quantity, units), only lines of which
 *               it is known which units came back
 */
function pg_orders_units_back(array $order_ids)
{
    $lines = array();
    $part = array();
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $counts = $order_ids ? array_filter(pg_credit_points_orders_counted($order_ids)) : array();

    if (!$counts) {
        return $lines;
    }

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.order_id, order_items.quantity
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.order_id IN (" . implode(', ', array_keys($counts)) . ") AND orders.status != 'cancelled'") as $row) {
        $id = (int) $row['id'];
        $back = pg_credit_points_units_taken($row['quantity'], $counts[(int) $row['order_id']][$id] ?? array());

        if ($back > 0) {
            $lines[$id] = array('quantity' => (int) $row['quantity'], 'back' => $back);

            if ($back < (int) $row['quantity']) {
                $part[] = $id;
            }
        }
    }

    $units = pg_order_made_state_units($part);

    foreach ($lines as $id => $line) {
        $of_line = pg_order_line_units_back($line['quantity'], $line['back'], $units['void'][$id] ?? array(), $units['named'][$id] ?? array());
        $lines[$id] = array('quantity' => $line['quantity'], 'units' => $of_line);
    }

    return array_filter($lines, function ($line) {
        return $line['units'] !== array();
    });
}

/**
 * The lines of an order of which nothing is to be sent any more, so no screen
 * promises a day for them: every unit was given back, or the order was
 * cancelled.
 *
 * @param int $order_id
 * @return array order item id => true
 */
function pg_order_lines_not_coming($order_id)
{
    $cancelled = (array) db_items("SELECT order_items.id FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id AND orders.status = 'cancelled'
        WHERE order_items.order_id = '" . (int) $order_id . "'");

    if ($cancelled) {
        return array_fill_keys(array_map('intval', array_column($cancelled, 'id')), true);
    }

    return array_fill_keys(array_keys(array_filter(pg_orders_units_back(array($order_id)), function ($line) {
        return count($line['units']) >= $line['quantity'];
    })), true);
}

/**
 * Whether the piece an answer is about was given back. One form for a whole
 * line is about all its units, so it is back only with the last of them. Pure.
 *
 * @param array|null $line  pg_orders_units_back() of the line
 * @param int        $piece form_data.quantity_number
 * @param int        $forms how many pieces of the line have answers
 * @return bool
 */
function pg_order_piece_is_back($line, $piece, $forms)
{
    if (!$line) {
        return false;
    }

    if (count($line['units']) >= $line['quantity']) {
        return true;
    }

    return ($forms > 1) && in_array((int) $piece, $line['units'], true);
}

/**
 * The word above the answers of a piece given back, on the customer's own
 * order page.
 *
 * @return string escaped HTML
 */
function pg_order_piece_back_html()
{
    return '<p class="product_form_returned mb-1"><strong>' . h(lang('Returned')) . '</strong></p>';
}

/**
 * The forms of a line for a custom layout, a piece given back marked by an
 * information field before its answers, which every layout already prints.
 *
 * @param array      $forms  get_form_review_info() of each piece, with its quantity_number
 * @param array|null $line   pg_orders_units_back() of the line
 * @param int        $pieces how many pieces of the line have answers
 * @return array
 */
function pg_order_reviews_with_back(array $forms, $line, $pieces)
{
    foreach ($forms as $key => $form) {
        if (pg_order_piece_is_back($line, $form['quantity_number'], $pieces)) {
            array_unshift($forms[$key]['fields'], array('type' => 'information', 'information' => pg_order_piece_back_html()));
        }
    }

    return $forms;
}

/**
 * How the tickets behind some records stand: one read of the records with
 * their orders, one or two of the refunds, and three more only where a line
 * was given back in part; never one a record.
 *
 * @param array $form_ids
 * @return array form id => array(state, back, quantity, order_id), only the
 *               records whose state is not ''; back and quantity are the
 *               line's units
 */
function pg_order_made_states(array $form_ids)
{
    $states = array();

    if (!pg_schema_has('forms', 'made_by_order_item_id')) {
        return $states;
    }

    foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $form_ids)))), 2000) as $chunk) {
        $lines = array();
        $orders = array();

        foreach ((array) db_items(
            "SELECT forms.id, order_items.id AS line, order_items.order_id, order_items.quantity, orders.status
            FROM forms
            INNER JOIN order_items ON order_items.id = forms.made_by_order_item_id
            INNER JOIN orders ON orders.id = order_items.order_id
            WHERE forms.id IN (" . implode(', ', $chunk) . ") AND forms.made_by_order_item_id > 0
            ORDER BY forms.id") as $row) {
            $id = (int) $row['line'];
            $lines[$id] = $lines[$id] ?? array('order_id' => (int) $row['order_id'], 'quantity' => (int) $row['quantity'],
                'cancelled' => ((string) $row['status'] === 'cancelled'), 'back' => 0, 'forms' => array());
            $lines[$id]['forms'][] = (int) $row['id'];

            if (!$lines[$id]['cancelled']) {
                $orders[(int) $row['order_id']] = (int) $row['order_id'];
            }
        }

        $counts = $orders ? pg_credit_points_orders_counted(array_values($orders)) : array();
        $part = array();

        foreach ($lines as $id => $line) {
            if ($line['cancelled'] || !isset($counts[$line['order_id']][$id])) {
                continue;
            }

            $lines[$id]['back'] = pg_credit_points_units_taken($line['quantity'], $counts[$line['order_id']][$id]);

            if (($lines[$id]['back'] > 0) && ($lines[$id]['back'] < $line['quantity'])) {
                $part[] = $id;
            }
        }

        $units = pg_order_made_state_units($part);

        foreach ($lines as $id => $line) {
            $of_line = pg_order_made_line_states($line, $units['forms'][$id] ?? $line['forms'], $units['void'][$id] ?? array(), $units['named'][$id] ?? array());

            foreach ($line['forms'] as $form_id) {
                if (($of_line[$form_id] ?? '') !== '') {
                    $states[$form_id] = array('state' => $of_line[$form_id], 'back' => $line['back'], 'quantity' => $line['quantity'], 'order_id' => $line['order_id']);
                }
            }
        }
    }

    return $states;
}

/**
 * What tells the units of lines given back in part: every record of the
 * line, its void tickets and the pieces its refunded returns name.
 *
 * @param int[] $lines order item ids
 * @return array forms, void, named, each order item id => int[]
 */
function pg_order_made_state_units(array $lines)
{
    $units = array('forms' => array(), 'void' => array(), 'named' => array());

    if (!$lines) {
        return $units;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    $in = implode(', ', $lines);

    foreach ((array) db_items("SELECT id, made_by_order_item_id AS line FROM forms WHERE made_by_order_item_id IN (" . $in . ") ORDER BY id") as $row) {
        $units['forms'][(int) $row['line']][] = (int) $row['id'];
    }

    if (pg_schema_has('event_tickets')) {
        foreach ((array) db_items("SELECT order_item_id AS line, unit FROM event_tickets WHERE order_item_id IN (" . $in . ") AND state = 'void'") as $row) {
            $units['void'][(int) $row['line']][] = (int) $row['unit'];
        }
    }

    if (pg_return_pieces_ready()) {
        foreach ((array) db_items(
            "SELECT order_return_items.order_item_id AS line, order_return_items.pieces
            FROM order_return_items
            INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
            WHERE order_return_items.order_item_id IN (" . $in . ") AND order_returns.refunded_at > 0 AND order_return_items.pieces IS NOT NULL") as $row) {
            $line = (int) $row['line'];
            $units['named'][$line] = pg_return_pieces_list(array_merge($units['named'][$line] ?? array(), pg_return_pieces_list($row['pieces'])));
        }
    }

    return $units;
}

/**
 * The records of some forms whose ticket was given back, whole or in part:
 * those of the lines a refund names, with what pg_order_made_states() says.
 *
 * @param string $state    given_back | partly_given_back
 * @param array  $page_ids the forms' pages, empty for every form
 * @return int[] form ids
 */
function pg_order_made_state_ids($state, array $page_ids = array())
{
    $pages = pg_order_made_state_pages_sql($page_ids);
    $ids = array();

    if (pg_returns_ready()) {
        $ids = (array) db_values(
            "SELECT DISTINCT forms.id
            FROM order_returns
            INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
            INNER JOIN forms ON forms.made_by_order_item_id = order_return_items.order_item_id
            WHERE order_returns.refunded_at > 0 AND order_return_items.order_item_id > 0" . $pages);
    }

    if (pg_schema_has('order_refunds', 'notes')) {
        $ids = array_merge($ids, (array) db_values(
            "SELECT DISTINCT forms.id
            FROM order_refunds
            INNER JOIN order_items ON order_items.order_id = order_refunds.order_id
            INNER JOIN forms ON forms.made_by_order_item_id = order_items.id
            WHERE order_refunds.refund_type = 'refund' AND order_refunds.notes LIKE '%lines:%'" . $pages));
    }

    $found = array();

    foreach (pg_order_made_states($ids) as $id => $record) {
        if ($record['state'] === $state) {
            $found[] = (int) $id;
        }
    }

    return $found;
}

/**
 * The condition that keeps the records of one state, over the forms table.
 *
 * @param string $state    a code of pg_order_made_state_list(), or standing:
 *                         every record but those of cancelled orders and of
 *                         tickets given back whole
 * @param array  $page_ids the forms' pages, empty for every form
 * @return string '' when it keeps every record
 */
function pg_order_made_state_sql($state, array $page_ids = array())
{
    if (!pg_order_made_state_used($page_ids)) {
        return ($state === 'standing') ? '' : '(0 = 1)';
    }

    $cancelled = "EXISTS (SELECT 1 FROM order_items AS made_line INNER JOIN orders AS made_order ON made_order.id = made_line.order_id
        WHERE made_line.id = forms.made_by_order_item_id AND made_order.status = 'cancelled')";

    if ($state === 'order_cancelled') {
        return '(forms.made_by_order_item_id > 0 AND ' . $cancelled . ')';
    }

    $ids = pg_order_made_state_ids(($state === 'standing') ? 'given_back' : $state, $page_ids);

    if ($state !== 'standing') {
        return $ids ? '(forms.id IN (' . implode(', ', $ids) . '))' : '(0 = 1)';
    }

    return '(forms.made_by_order_item_id = 0 OR (NOT ' . $cancelled . ($ids ? ' AND forms.id NOT IN (' . implode(', ', $ids) . ')' : '') . '))';
}

/**
 * The condition a list of attendees adds to its own: without the records of
 * cancelled orders and of tickets given back whole.
 *
 * @param array $page_ids the forms' pages, empty for every form
 * @return string starting with AND, or '' when it leaves nothing out
 */
function pg_order_made_attendees_sql(array $page_ids = array())
{
    $sql = pg_order_made_state_sql('standing', $page_ids);

    return ($sql !== '') ? ' AND ' . $sql : '';
}

/**
 * The pill that says how a record's ticket stands: "Order cancelled",
 * "Ticket given back", or "Partly given back: 2 of 5".
 *
 * @param array|null $record a record of pg_order_made_states()
 * @return string HTML, '' for a ticket that stands
 */
function pg_order_made_state_pill($record)
{
    $text = pg_order_made_state_text($record);

    return ($text === '') ? '' : '<span class="pg-pill pg-tone-' . pg_order_made_state_list()[$record['state']][1] . '">' . h($text) . '</span>';
}

/**
 * The words of pg_order_made_state_pill(), plain.
 *
 * @param array|null $record
 * @return string
 */
function pg_order_made_state_text($record)
{
    $list = pg_order_made_state_list();

    if (!is_array($record) || !isset($list[$record['state']])) {
        return '';
    }

    return ($record['state'] === 'partly_given_back')
        ? lang(array('string' => 'Partly given back: {var:1} of {var:2}', 'vars' => array((int) $record['back'], (int) $record['quantity'])))
        : $list[$record['state']][0];
}
