<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guest list of ticket check-in (event_check_in.php): the tickets of the
 * picked date or product, a page at a time, all of them, those still to come
 * or those who came, with the name search inside it, and the same list as a
 * file.
 *
 * The next page starts after the last ticket drawn, by its place in the
 * order (buyer, order line, unit) and not by a number of rows: a guest
 * checked in leaves "Not checked in", and a page counted in rows would step
 * over as many guests as came in meanwhile.
 *
 * Loaded by includes/fn/event_check_in.php.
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
 * The variable names of a product form's field that holds the guest's phone,
 * read by PHP and MySQL alike on the name in lower case: the panel maps no
 * product form field to a contact's phone.
 */
define('PG_CHECK_IN_PHONE_FIELD_PATTERN', '(^|[^a-z0-9])((mobile|cell|tele)?phone|mobile|gsm|handy|movil|telefon[ou]?|tel)($|[^a-z0-9])');

/** The tickets a page of the list holds. */
define('PG_CHECK_IN_LIST_PAGE', 50);

/** The tickets a read of the export holds. */
define('PG_CHECK_IN_EXPORT_SLICE', 500);

/**
 * Which of the date's tickets are asked for: all, not_in (those still to
 * come) or in (those who came). Pure.
 *
 * @param mixed $value
 * @return string all for anything else
 */
function pg_check_in_list_show($value)
{
    return in_array($value, array('not_in', 'in'), true) ? $value : 'all';
}

/**
 * The guest search's condition and its values. A name: every word of it in
 * the buyer's name, or every word in the unit's product form, read by the
 * tickets page's rule (the contact's name fields, or a field named for the
 * guest, PG_EVENT_TICKET_GUEST_FIELD_PATTERN); first and last name are two
 * rows there, so each word is looked for on its own. A phone: the buyer's
 * or the one on the unit's form. An order number. Pure but for asking the
 * panel's language when $turkish is null.
 *
 * @param string      $text    the trimmed search text
 * @param string|null $turkish pg_list_search_where()'s
 * @return array sql, params
 */
function pg_check_in_search_where($text, $turkish = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $text = mb_substr((string) $text, 0, 100);
    $words = array_slice(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: array($text), 0, 6);
    $order_number = pg_check_in_search_order_number($text);
    $phone = pg_check_in_search_phone($text);
    $form = "EXISTS (
                    SELECT 1 FROM form_data
                    LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
                    WHERE
                        (form_data.order_item_id = t.order_item_id)
                        AND (form_data.quantity_number = t.unit)" . pg_form_data_part_sql(0) . "
                        AND ";

    $buyer = pg_list_search_where($words, array("CONCAT_WS(' ', orders.billing_first_name, orders.billing_last_name)"), array(), $turkish);
    $found = array($buyer['sql']);
    $params = $buyer['params'];
    $guest = array();

    foreach ($words as $word) {
        $match = pg_list_search_where(array($word), array('form_data.data'), array(), $turkish);
        $guest[] = $form . "((form_fields.contact_field IN ('first_name', 'last_name')) OR (LOWER(form_data.name) REGEXP ?))
                        AND " . $match['sql'] . ')';
        $params = array_merge($params, array(PG_EVENT_TICKET_GUEST_FIELD_PATTERN), $match['params']);
    }

    $found[] = '(' . implode(' AND ', $guest) . ')';

    if ($order_number > 0) {
        $found[] = '(orders.order_number = ?)';
        $params[] = $order_number;
    }

    if ($phone !== '') {
        $found[] = '(' . pg_sms_number_sql('orders.billing_phone_number') . ' LIKE ?)';
        $found[] = $form . "((form_fields.contact_field IN ('mobile_phone', 'business_phone', 'home_phone')) OR (LOWER(form_data.name) REGEXP ?))
                        AND (" . pg_sms_number_sql('form_data.data') . ' LIKE ?))';
        array_push($params, '%' . $phone . '%', PG_CHECK_IN_PHONE_FIELD_PATTERN, '%' . $phone . '%');
    }

    return array('sql' => '(
                ' . implode('
                OR ', $found) . ')', 'params' => $params);
}

/**
 * The list's statement and values, one row more than a page so that the
 * screen knows there are more. A void ticket is no guest of the date and is
 * left out, but a search among all of them finds it: a guest whose order was
 * cancelled is told so instead of "No guest found". Pure but for
 * pg_check_in_search_where().
 *
 * @param array       $pick
 * @param array       $ask     show (pg_check_in_list_show()), q (search
 *                             text, '' for none), after (the last ticket
 *                             drawn: last_name, first_name, order_item_id,
 *                             unit; null for the first page), limit
 * @param bool        $series  the pick is a date of a series
 * @param string|null $turkish pg_list_search_where()'s
 * @return array sql, params
 */
function pg_check_in_list_sql(array $pick, array $ask = array(), $series = false, $turkish = null)
{
    $show = pg_check_in_list_show($ask['show'] ?? 'all');
    $q = trim((string) ($ask['q'] ?? ''));
    $after = $ask['after'] ?? null;
    $limit = max(1, (int) ($ask['limit'] ?? PG_CHECK_IN_LIST_PAGE));
    $where = pg_check_in_pick_where($pick, $series);
    $and = array($where['sql']);
    $params = $where['params'];
    $join = '';

    // A series ticket came when it was entered on this date; its own row
    // stays valid.
    if ($series && ($show !== 'all')) {
        $came = pg_check_in_series_read($pick, true);
        $join = $came['join'];
        $params = array_merge($came['params'], $params);
    }

    if ($show !== 'all') {
        if ($series) {
            $and[] = "(t.state <> 'void') AND " . (($show === 'in') ? $came['used'] : '(NOT ' . $came['used'] . ')');
        } else {
            $and[] = "(t.state = '" . (($show === 'in') ? 'used' : 'valid') . "')";
        }
    } elseif ($q === '') {
        $and[] = "(t.state <> 'void')";
    }

    if ($q !== '') {
        $search = pg_check_in_search_where($q, $turkish);
        $and[] = $search['sql'];
        $params = array_merge($params, $search['params']);
    }

    if (is_array($after)) {
        $and[] = "((COALESCE(orders.billing_last_name, ''), COALESCE(orders.billing_first_name, ''), t.order_item_id, t.unit) > (?, ?, ?, ?))";
        array_push($params, (string) $after['last_name'], (string) $after['first_name'], (int) $after['order_item_id'], (int) $after['unit']);
    }

    return array(
        'sql'    => "SELECT " . PG_CHECK_IN_TICKET_COLUMNS . ", " . pg_check_in_payment_columns_sql() . "
        FROM event_tickets AS t
        LEFT JOIN orders ON orders.id = t.order_id
        LEFT JOIN user ON user.user_id = t.used_by" . $join . "
        WHERE
            " . implode("
            AND ", $and) . "
        ORDER BY COALESCE(orders.billing_last_name, ''), COALESCE(orders.billing_first_name, ''), t.order_item_id, t.unit
        LIMIT " . ($limit + 1),
        'params' => $params,
    );
}

/**
 * Where a ticket stands in the list's order, for the page after it. Pure.
 *
 * @param array $ticket
 * @return array last_name, first_name, order_item_id, unit
 */
function pg_check_in_list_place(array $ticket)
{
    return array(
        'last_name'     => (string) ($ticket['billing_last_name'] ?? ''),
        'first_name'    => (string) ($ticket['billing_first_name'] ?? ''),
        'order_item_id' => (int) $ticket['order_item_id'],
        'unit'          => (int) $ticket['unit'],
    );
}

/**
 * A page of the list, each ticket as the door reads it on the pick's date,
 * with its guest's name, how many places of its reservation came and its kind.
 *
 * @param array $pick
 * @param array $ask  show, q, limit, and after_id (the last ticket drawn, 0
 *                    for the first page) or after (pg_check_in_list_place())
 * @return array tickets, more
 */
function pg_check_in_list(array $pick, array $ask = array())
{
    $limit = max(1, (int) ($ask['limit'] ?? PG_CHECK_IN_LIST_PAGE));

    if (!empty($ask['after_id'])) {
        $last = pg_check_in_ticket_find('id', (int) $ask['after_id']);

        // The last ticket's order was deleted meanwhile: the list starts
        // again, and the screen leaves out the tickets it has.
        $ask['after'] = is_array($last) ? pg_check_in_list_place($last) : null;
    }

    $series = pg_check_in_pick_is_series($pick);
    $list = pg_check_in_list_sql($pick, $ask, $series);
    $tickets = pg_check_in_rows($list['sql'], $list['params']);
    $more = count($tickets) > $limit;
    $tickets = pg_check_in_series_overlay(pg_check_in_with_names(array_slice($tickets, 0, $limit)), $pick);

    return array('tickets' => pg_check_in_with_kinds(pg_check_in_with_came($tickets, $pick)), 'more' => $more);
}

/**
 * The statement of how many places order lines hold and how many of them
 * came: void tickets hold none. Pure.
 *
 * @param int[] $line_ids
 * @param array $pick
 * @param bool  $series pg_check_in_pick_is_series()
 * @return array sql, params
 */
function pg_check_in_came_sql(array $line_ids, array $pick, $series)
{
    $came = pg_check_in_series_read($pick, $series);

    return array(
        'sql'    => "SELECT t.order_item_id, COUNT(*) AS places, SUM(" . $came['used'] . ") AS came
            FROM event_tickets AS t" . $came['join'] . "
            WHERE (t.order_item_id IN (" . implode(',', array_fill(0, count($line_ids), '?')) . ")) AND (t.state <> 'void')
            GROUP BY t.order_item_id",
        'params' => array_merge($came['params'], array_values($line_ids)),
    );
}

/**
 * Adds to each ticket how many places its reservation holds and how many of
 * them came: one query for the lines. On a day each is told its entry.
 *
 * @param array $tickets
 * @param array $pick
 * @return array the tickets with places, came and, on a day, entry (its
 *               hour)
 */
function pg_check_in_with_came(array $tickets, array $pick)
{
    $lines = array_values(array_unique(array_map('intval', array_column($tickets, 'order_item_id'))));
    $came = array();

    if ($lines) {
        $statement = pg_check_in_came_sql($lines, $pick, pg_check_in_pick_is_series($pick));

        foreach (pg_check_in_rows($statement['sql'], $statement['params']) as $row) {
            $came[(int) $row['order_item_id']] = $row;
        }
    }

    foreach ($tickets as $i => $ticket) {
        $line = $came[(int) $ticket['order_item_id']] ?? array();
        $tickets[$i]['places'] = (int) ($line['places'] ?? 0);
        $tickets[$i]['came'] = (int) ($line['came'] ?? 0);
        $entry = pg_check_in_day_entry($pick, (int) $ticket['calendar_event_id']);
        $tickets[$i]['entry'] = ($entry === null) ? '' : pg_check_in_day_entry_label($entry);
    }

    return $tickets;
}

/**
 * Adds to each ticket the kind it is, where its event sells several: a
 * reservation of a pitch and of the levy beside it is a line each, and
 * without the kind both read "ticket 1 of 2". One query for the lines, none
 * on a date whose event sells one product.
 *
 * @param array $tickets
 * @return array the tickets with kind, '' where the event has one product
 */
function pg_check_in_with_kinds(array $tickets)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');

    $event_ids = array_values(array_unique(array_filter(array_map('intval', array_column($tickets, 'calendar_event_id')))));
    $several = array();

    // The events' rows are read at once.
    pg_event_ticket_kind_rows($event_ids);

    foreach ($event_ids as $event_id) {
        $several[$event_id] = pg_event_ticket_form_on($event_id);
    }

    $line_ids = array();

    foreach ($tickets as $ticket) {
        if (!empty($several[(int) $ticket['calendar_event_id']])) {
            $line_ids[(int) $ticket['order_item_id']] = true;
        }
    }

    $titles = array();

    if ($line_ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

        foreach (pg_check_in_rows(
            "SELECT order_items.id, " . pg_order_line_name_sql() . " AS title
            FROM order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.id IN (" . implode(',', array_fill(0, count($line_ids), '?')) . ")",
            array_keys($line_ids)) as $row) {
            $titles[(int) $row['id']] = (string) $row['title'];
        }
    }

    return pg_check_in_kinds_named($tickets, $several, $titles);
}

/**
 * The tickets with the name of their kind. Pure.
 *
 * @param array $tickets
 * @param array $several event id => whether it sells several kinds
 * @param array $titles  order line id => its product's name
 * @return array
 */
function pg_check_in_kinds_named(array $tickets, array $several, array $titles)
{
    foreach ($tickets as $i => $ticket) {
        $tickets[$i]['kind'] = empty($several[(int) $ticket['calendar_event_id']]) ? '' : trim((string) ($titles[(int) $ticket['order_item_id']] ?? ''));
    }

    return $tickets;
}

/**
 * The buyer's name where the ticket names somebody else: a ticket passed on
 * to a friend stands under the buyer's name in the list, so the row says
 * who booked it. Pure.
 *
 * @param array $ticket
 * @return string '' when the guest is the buyer
 */
function pg_check_in_booked_by(array $ticket)
{
    $buyer = pg_check_in_guest_name(array(), $ticket);

    return (mb_strtolower($buyer) === mb_strtolower(trim((string) ($ticket['guest_name'] ?? '')))) ? '' : $buyer;
}

/**
 * When and by whom a ticket was checked in, on the site's clock as the
 * event's date and the list's file are.
 *
 * @param array $ticket used_at, used_by_name
 * @return string
 */
function pg_check_in_used_text(array $ticket)
{
    $when = ((int) ($ticket['used_at'] ?? 0) > 0)
        ? strip_tags((string) get_absolute_time(array('timestamp' => (int) $ticket['used_at'], 'timezone_type' => 'site')))
        : '';
    $by = (string) ($ticket['used_by_name'] ?? '');

    return ($by !== '')
        ? lang(array('string' => 'checked in {var:1} by {var:2}', 'vars' => array($when, $by)))
        : lang(array('string' => 'checked in {var:1}', 'vars' => array($when)));
}

/**
 * Whether a ticket's unit was taken off its line when the reservation was
 * made smaller (pg_event_ticket_unit_stands_sql()). Pure.
 *
 * @param array $ticket unit_stands
 * @return bool
 */
function pg_check_in_unit_dropped(array $ticket)
{
    return isset($ticket['unit_stands']) && ((int) $ticket['unit_stands'] === 0);
}

/**
 * A ticket's place among those of its line, "ticket 1 of 3"; a ticket taken
 * off the line has its number alone. Pure but for the language.
 *
 * @param array $ticket unit, line_tickets, unit_stands
 * @return string
 */
function pg_check_in_ticket_of(array $ticket)
{
    $unit = (int) $ticket['unit'];

    return pg_check_in_unit_dropped($ticket)
        ? lang(array('string' => 'Ticket {var:1}', 'vars' => array($unit)))
        : lang(array('string' => 'ticket {var:1} of {var:2}', 'vars' => array($unit, max($unit, (int) ($ticket['line_tickets'] ?? 0)))));
}

/**
 * Why a void ticket lets nobody in: while the order stands, a refunded
 * return voids its units, and a reservation made smaller those it lost.
 *
 * @param array|null $ticket order_status, unit_stands
 * @return string
 */
function pg_check_in_void_text($ticket)
{
    if (!is_array($ticket) || !isset($ticket['order_status']) || ((string) $ticket['order_status'] === 'cancelled')) {
        return lang('Its order was cancelled.');
    }

    return pg_check_in_unit_dropped($ticket) ? lang('Its reservation was made smaller.') : lang('It was returned.');
}

/**
 * The columns of the joined orders row that pg_check_in_awaiting_payment()
 * reads, for the statement that reads the tickets: a page of tickets needs
 * no further query. Pure but for asking the schema.
 *
 * @param bool|null $short_ready pg_order_gift_card_short_ready(), read when
 *                               null
 * @return string
 */
function pg_check_in_payment_columns_sql($short_ready = null)
{
    return 'orders.payment_method, orders.transaction_id, orders.paid_at, orders.order_date, orders.type, orders.total, '
        . pg_order_gift_card_short_select_sql('orders', ($short_ready === null) ? pg_order_gift_card_short_ready() : (bool) $short_ready);
}

/**
 * Whether a ticket's order still awaits its payment, by the reader of the
 * order's own screens (pg_order_awaiting_payment()). It says nothing about
 * who may come in: a ticket goes out before the payment. Pure but for the
 * settings its reader asks.
 *
 * @param array $ticket the ticket with its order_id, pg_check_in_payment_columns_sql() and
 *                      its order's status, as order_status or status
 * @return bool|null null when it is not told: a void ticket, which lets
 *                   nobody in, and an order that is gone or was not read.
 *                   false says that nothing is awaited, which is not "paid":
 *                   an order with nothing to pay is false too
 */
function pg_check_in_awaiting_payment(array $ticket)
{
    if (((string) ($ticket['state'] ?? '') === 'void') || !isset($ticket['paid_at'])) {
        return null;
    }

    return pg_order_awaiting_payment(array('id' => (int) ($ticket['order_id'] ?? 0), 'status' => (string) ($ticket['order_status'] ?? ($ticket['status'] ?? ''))) + $ticket);
}

/**
 * The words of that mark, as the orders list's pill has them: neither the
 * amount nor the way of payment.
 *
 * @param array|null $ticket
 * @return string '' for a ticket without the mark
 */
function pg_check_in_awaiting_text($ticket)
{
    return (is_array($ticket) && (pg_check_in_awaiting_payment($ticket) === true)) ? lang('Awaiting Payment') : '';
}

/**
 * A ticket as a row of the list.
 *
 * @param array $ticket a ticket of pg_check_in_list()
 * @return array id, line (tickets of one line change their "came" together),
 *               name, of (booked by, the kind, ticket 1 of 2, the order), came ('' for
 *               a reservation of one place), entry (its hour, '' but on
 *               a day), state, pill, tone, note,
 *               awaiting (pg_check_in_awaiting_text()), move (whether
 *               "Move to another date" is offered: nobody of the
 *               reservation came yet)
 */
function pg_check_in_row_out(array $ticket)
{
    $booked_by = pg_check_in_booked_by($ticket);
    $places = (int) ($ticket['places'] ?? 0);
    $state = (string) $ticket['state'];
    $name = trim((string) ($ticket['guest_name'] ?? ''));

    return array(
        'id'    => (int) $ticket['id'],
        'line'  => (int) $ticket['order_item_id'],
        'name'  => ($name !== '') ? $name : lang('No name'),
        'of'    => pg_check_in_detail_join(array(
            ($booked_by !== '') ? lang(array('string' => 'Booked by {var:1}', 'vars' => array($booked_by))) : '',
            (string) ($ticket['kind'] ?? ''),
            pg_check_in_ticket_of($ticket),
            lang(array('string' => 'Order #{var:1}', 'vars' => array((string) ($ticket['order_number'] ?? '')))),
        )),
        'came'  => ($places > 1)
            ? lang(array('string' => '{var:1} of {var:2} checked in', 'vars' => array((int) ($ticket['came'] ?? 0), $places)))
            : '',
        'entry' => (string) ($ticket['entry'] ?? ''),
        'state' => $state,
        'pill'  => ($state === 'used') ? lang('Checked in') : (($state === 'void') ? lang('Voided') : ''),
        'tone'  => ($state === 'used') ? 'teal' : (($state === 'void') ? 'rose' : 'gray'),
        'note'  => ($state === 'used') ? pg_check_in_used_text($ticket) : (($state === 'void') ? pg_check_in_void_text($ticket) : ''),
        'awaiting' => pg_check_in_awaiting_text($ticket),
        'move'  => ($state === 'valid') && ((int) $ticket['calendar_event_id'] > 0) && ((int) ($ticket['came'] ?? 0) === 0),
    );
}

/**
 * One ticket as the list draws it now, for the answer to a check-in or an
 * undo. A guest who was in already is told apart from one let in by this
 * press.
 *
 * @param array  $ticket a row of pg_check_in_ticket_find()
 * @param array  $pick
 * @param string $answer pg_check_in_run()'s
 * @return array pg_check_in_row_out()
 */
function pg_check_in_row_now(array $ticket, array $pick, $answer = '')
{
    $ticket = pg_check_in_with_came(array($ticket), $pick)[0];
    $row = pg_check_in_row_out(isset($ticket['kind']) ? $ticket : pg_check_in_with_kinds(array($ticket))[0]);

    return ($answer === 'used') ? array('pill' => lang('Already checked in'), 'tone' => 'amber') + $row : $row;
}

/**
 * The words an empty list is shown with. A guest searched for under one
 * filter may stand under another, so that is not "No guest found". Pure but
 * for the language.
 *
 * @param string $show pg_check_in_list_show()
 * @param string $q    the search text
 * @return string
 */
function pg_check_in_list_empty_text($show, $q)
{
    if ((string) $q !== '') {
        return ($show === 'all') ? lang('No guest found.') : lang('No guest found under this filter. Choose All to look among every guest.');
    }

    if ($show === 'not_in') {
        return lang('Nobody is left to check in.');
    }

    return ($show === 'in') ? lang('Nobody has checked in yet.') : lang('Nobody holds a ticket for this date.');
}

/**
 * The condition of a pick's dates on a table that keeps an event and its
 * date number. Pure.
 *
 * @param array  $pick
 * @param bool   $series
 * @param string $table
 * @return string
 */
function pg_check_in_reserved_where(array $pick, $series, $table)
{
    $sql = array();

    foreach (pg_check_in_pick_lines($pick, $series) as $line) {
        $sql[] = '((' . $table . '.calendar_event_id = ' . $line['event_id'] . ') AND (' . $table . '.recurrence_number = ' . $line['number'] . '))';
    }

    return '(' . implode(' OR ', $sql) . ')';
}

/**
 * The statement of the places reserved on a pick that have no ticket:
 * orders placed while tickets were off, or the places of a line past the
 * tickets a line gives. Places given back by a refunded return are nobody's.
 *
 * @param array $pick   an event's date, or a day with entries
 * @param bool  $series the pick is a date of a series
 * @return string
 */
function pg_check_in_without_ticket_sql(array $pick, $series)
{
    return "SELECT SUM(GREATEST(CAST(order_items.quantity AS SIGNED) - " . pg_calendar_event_returned_sql() . "
            - (SELECT COUNT(*) FROM event_tickets AS t WHERE (t.order_item_id = order_items.id) AND (t.state <> 'void')), 0))
        FROM order_items
        JOIN orders ON orders.id = order_items.order_id
        WHERE " . pg_check_in_reserved_where($pick, $series, 'order_items') . "
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql();
}

/**
 * Who has to do with the date and is in no row: places without a ticket and
 * the waiting list, which holds no place. A series' dates share one waiting
 * list, on date 0, as they share their places.
 *
 * @param array $pick
 * @return string[]
 */
function pg_check_in_list_notes(array $pick)
{
    if (!pg_check_in_pick_lines($pick)) {
        return array();
    }

    $series = pg_check_in_pick_is_series($pick);
    $notes = array();
    $without = (int) db_value(pg_check_in_without_ticket_sql($pick, $series));

    if ($without > 0) {
        $notes[] = ($without === 1)
            ? lang('1 place was reserved without a ticket, so it is not in this list: look for its order under Orders.')
            : lang(array('string' => '{var:1} places were reserved without a ticket, so they are not in this list: look for their orders under Orders.', 'vars' => array($without)));
    }

    $waiting = pg_stock_notify_event_ready()
        ? (int) db_value("SELECT COUNT(*) FROM stock_notify WHERE " . pg_check_in_reserved_where($pick, $series, 'stock_notify') . " AND (sent_at = 0)")
        : 0;

    if ($waiting > 0) {
        $notes[] = ($waiting === 1)
            ? lang('1 person is on the waiting list and holds no place.')
            : lang(array('string' => '{var:1} people are on the waiting list and hold no place.', 'vars' => array($waiting)));
    }

    return $notes;
}

/**
 * A ticket's line in the list's file. Pure but for the language.
 *
 * @param array $ticket a ticket of pg_check_in_list()
 * @param bool  $day    whether the file is a whole day's: its entry comes first
 * @return array cells in the order of pg_check_in_export_headings()
 */
function pg_check_in_export_row(array $ticket, $day = false)
{
    $state = (string) $ticket['state'];
    $used = ($state === 'used');

    $cells = array(
        (string) ($ticket['guest_name'] ?? ''),
        pg_check_in_guest_name(array(), $ticket),
        (string) ($ticket['order_number'] ?? ''),
        (string) (int) $ticket['unit'],
        (string) max(pg_check_in_unit_dropped($ticket) ? 0 : (int) $ticket['unit'], (int) ($ticket['line_tickets'] ?? 0)),
        $used ? lang('Checked in') : (($state === 'void') ? lang('Voided') : lang('Not checked in')),
        ($used && ((int) $ticket['used_at'] > 0)) ? pg_csv_export_time((int) $ticket['used_at']) : '',
        $used ? (string) ($ticket['used_by_name'] ?? '') : '',
        pg_check_in_awaiting_text($ticket),
        (string) ($ticket['kind'] ?? ''),
    );

    return $day ? array_merge(array((string) ($ticket['entry'] ?? '')), $cells) : $cells;
}

/**
 * @param bool $day whether the file is a whole day's
 * @return string[]
 */
function pg_check_in_export_headings($day = false)
{
    $headings = array(lang('Guest'), lang('Booked by'), lang('Order'), lang('Ticket'), lang('Tickets'), lang('Status'), lang('Checked in at'), lang('Checked in by'), lang('Payment'), lang('Kind of ticket'));

    return $day ? array_merge(array(lang('Entry time')), $headings) : $headings;
}

/**
 * Prints the whole list as CSV, read a slice at a time.
 *
 * @param array         $pick
 * @param array         $ask  show, q
 * @param callable|null $read pg_check_in_list()
 * @return int the tickets printed
 */
function pg_check_in_export_print(array $pick, array $ask, $read = null)
{
    $read = ($read === null) ? 'pg_check_in_list' : $read;
    $line = function (array $cells) {
        echo '"' . implode('","', array_map('csv_cell', $cells)) . '"' . "\r\n";
    };
    $ask = array('limit' => PG_CHECK_IN_EXPORT_SLICE, 'after' => null) + $ask;
    $printed = 0;

    $day = ($pick['kind'] === 'day');
    $line(pg_check_in_export_headings($day));

    do {
        $page = call_user_func($read, $pick, $ask);

        foreach ($page['tickets'] as $ticket) {
            $line(pg_check_in_export_row($ticket, $day));
            $ask['after'] = pg_check_in_list_place($ticket);
            $printed++;
        }
    } while ($page['more'] && $page['tickets']);

    return $printed;
}

/**
 * The pick an address asks for: ?pick= itself, or ?event= the first of that
 * event's dates in the pick list, which is the one that comes next; its
 * first date when none of them is there. Pure.
 *
 * @param mixed $pick     $_GET['pick']
 * @param mixed $event_id $_GET['event']
 * @param array $picks    pg_check_in_picks()
 * @return array|null pg_check_in_pick_parse()
 */
function pg_check_in_pick_asked($pick, $event_id, array $picks)
{
    $asked = pg_check_in_pick_parse($pick);

    if (($asked !== null) || !is_string($event_id)) {
        return $asked;
    }

    $first = pg_check_in_pick_parse('e-' . $event_id . '-0');

    if ($first === null) {
        return null;
    }

    foreach ($picks as $row) {
        $one = pg_check_in_pick_parse($row['value']);

        if (($one !== null) && ($one['event_id'] === $first['event_id']) && ($one['kind'] === 'event')) {
            return $one;
        }
    }

    return $first;
}

/**
 * The option of a date that is asked for and not in the pick list: one that
 * ended more than a day ago, so that who did not come can be read later, one
 * without a ticket yet, or one taken off the calendar.
 *
 * @param array $pick an event's date, or an earlier day while its entries still run
 * @return array|null value, label, detail; null when the event is gone
 */
function pg_check_in_pick_outside(array $pick)
{
    if (($pick['kind'] === 'day') && $pick['entries']) {
        return array('value' => pg_check_in_pick_value($pick), 'label' => lang('An earlier day, all entries'), 'detail' => pg_check_in_day_text($pick['day']));
    }

    $event = ($pick['kind'] === 'event') ? get_calendar_event((int) $pick['event_id'], (int) $pick['recurrence_number']) : null;

    if (!is_array($event)) {
        return null;
    }

    $gone = pg_calendar_event_date_gone_now((int) $pick['event_id'], (int) $pick['recurrence_number']);

    return array(
        'value'  => pg_check_in_pick_value($pick),
        'label'  => (string) $event['name'],
        'detail' => pg_check_in_detail_join(array(
            pg_check_in_event_date($event),
            pg_text_without_tags($event['location']),
            $gone ? lang('Not on the calendar') : (pg_check_in_date_ended($event, time()) ? lang('Ended') : ''),
        )),
    );
}

/**
 * The link of Edit Event to the check-in of its date: shown for an event
 * that takes reservations or has tickets, to whom this screen lets edit the
 * event, so may check its guests in.
 *
 * @param int    $event_id
 * @param string $number the date's number as asked for, '' for none
 * @return string '' when there is nothing to check in
 */
function pg_check_in_event_link($event_id, $number)
{
    $event_id = (int) $event_id;

    if (!pg_event_tickets_ready()) {
        return '';
    }

    $tickets = (bool) db_value("SELECT id FROM event_tickets WHERE calendar_event_id = '" . $event_id . "' LIMIT 1");

    if (!$tickets && (!pg_event_tickets_switch_on()
        || ((int) db_value("SELECT reservations FROM calendar_events WHERE id = '" . $event_id . "'") !== 1))) {
        return '';
    }

    return 'event_check_in.php?' . ((preg_match('/^[0-9]{1,9}$/', (string) $number) === 1)
        ? 'pick=e-' . $event_id . '-' . (int) $number
        : 'event=' . $event_id);
}
