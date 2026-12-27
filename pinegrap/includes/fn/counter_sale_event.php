<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An event's tickets in Create Order: a product that an event sells is put on
 * the cart without a date and its line asks for one, among the event's dates
 * with places left (add_order.php). The places are taken when the sale is
 * completed; until then the locks of its dates keep two sales, or a sale and
 * a checkout, from selling the last places twice.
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

require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/** A date number no event has: the line is written with it, then without a date. */
const PG_COUNTER_EVENT_NO_DATE = 4294967295;

/**
 * The products of a cart that an event sells (pg_event_ticket_sold_by()).
 *
 * @param array $product_ids
 * @return array product id => event_id, name, occurrence, only
 */
function pg_counter_event_sold(array $product_ids)
{
    return pg_event_ticket_sold_by($product_ids);
}

/**
 * Whether a product is nothing but an event's ticket, so that its line asks
 * for a date.
 *
 * @param int $product_id
 * @return bool
 */
function pg_counter_event_asks($product_id)
{
    return !empty(pg_event_ticket_sold_by(array($product_id))[(int) $product_id]['only']);
}

/**
 * Why a product cannot be sold at the counter. One that is nothing but an
 * event's ticket can: its line asks for the date.
 *
 * @param array $product as local_sale_product_refusal() takes it, with id
 * @return string
 */
function pg_counter_event_refusal(array $product)
{
    $event = pg_event_ticket_sold_by(array($product['id']))[(int) $product['id']] ?? null;

    return local_sale_product_refusal(!empty($event['only']) ? array('calendar_event_id' => $event['event_id']) + $product : $product);
}

/**
 * Puts tickets on the cart that have no date yet: on the product's line
 * without one, else on a new line. Runs inside local_sale_with_cart().
 *
 * @param array $product
 * @param int   $quantity
 * @return mixed false when the product cannot be added (add_order_item())
 */
function pg_counter_event_add(array $product, $quantity)
{
    // The shop's prices are being carried over to another base currency.
    if (pg_base_move_sale_held()) {
        return false;
    }

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $line_id = pg_counter_event_undated($order_id, $product['id']);

    if ($line_id > 0) {
        db_q("UPDATE order_items SET quantity = quantity + ? WHERE id = ?", array((string) (int) $quantity, (string) $line_id));

        return $line_id;
    }

    $event = pg_event_ticket_sold_by(array($product['id']))[(int) $product['id']];
    $added = add_order_item($product['id'], $quantity, (int) $product['price'], 'myself', '', $event['event_id'], PG_COUNTER_EVENT_NO_DATE);

    db_q("UPDATE order_items SET calendar_event_id = 0, recurrence_number = 0 WHERE (order_id = ?) AND (product_id = ?) AND (recurrence_number = ?)",
        array((string) $order_id, (string) (int) $product['id'], (string) PG_COUNTER_EVENT_NO_DATE));

    return $added;
}

/**
 * The cart's line of a product that has no date.
 *
 * @param int $order_id
 * @param int $product_id
 * @return int 0 for none
 */
function pg_counter_event_undated($order_id, $product_id)
{
    return (int) db_value("SELECT id FROM order_items WHERE (order_id = '" . (int) $order_id . "') AND (product_id = '" . (int) $product_id . "')
        AND (calendar_event_id = '0') AND (added_by_offer = '0') ORDER BY id DESC LIMIT 1");
}

/**
 * The cart's lines as pg_counter_event_errors() reads them.
 *
 * @param int $order_id
 * @return array line id => id, product_id, product_name, quantity,
 *               calendar_event_id, recurrence_number
 */
function pg_counter_event_cart($order_id)
{
    return array_column((array) db_items("SELECT id, product_id, product_name, quantity, calendar_event_id, recurrence_number, added_by_offer
        FROM order_items WHERE order_id = '" . (int) $order_id . "' AND saved_for_later = '0' ORDER BY id"), null, 'id');
}

/**
 * A cart line as the dates it may have are looked up: no event sells it yet,
 * so only published events that do are asked.
 *
 * @param array $line product_id, quantity
 * @return array as pg_event_ticket_move_line() gives one
 */
function pg_counter_event_wanted(array $line)
{
    return array('product_id' => (int) $line['product_id'], 'calendar_event_id' => 0, 'recurrence_number' => 0,
        'quantity' => (int) $line['quantity'], 'places_taken' => null, 'pieces' => (int) $line['quantity']);
}

/**
 * What is wrong with the dates of a sale's lines: a ticket without one, a
 * date that is gone or over, more pieces than it has places for or than its
 * kind may sell. The lines of one date share its places. "Bookings close"
 * does not bind staff.
 *
 * @param array $lines    rows with id, product_id, quantity,
 *                        calendar_event_id and recurrence_number; rows
 *                        without the event are left alone
 * @param bool  $complete the sale is being completed: a ticket without its
 *                        date, and one without a place that stands alone on
 *                        its date, are wrong only then
 * @param int   $now
 * @return array line id => sentence
 */
function pg_counter_event_errors(array $lines, $complete, $now)
{
    $errors = array();
    $dated = array();
    $undated = array();

    foreach ($lines as $line) {
        if ((int) ($line['calendar_event_id'] ?? 0) > 0) {
            $dated[] = $line;
        } elseif (isset($line['calendar_event_id'])) {
            $undated[(int) $line['id']] = (int) $line['product_id'];
        }
    }

    foreach (($complete && $undated) ? array_intersect_key(pg_event_ticket_sold_by($undated), array_flip($undated)) : array() as $product_id => $event) {
        if ($event['only']) {
            $errors += array_fill_keys(array_keys($undated, $product_id, true), lang('Choose the date of this ticket.'));
        }
    }

    if (!$dated) {
        return $errors;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move.php');
    pg_event_ticket_kinds_cache(true);
    $taken = array();
    $pieces = array();
    $standing = array();
    $spots = array();

    foreach ($dated as $line) {
        $id = (int) $line['id'];
        $event_id = (int) $line['calendar_event_id'];
        $number = (int) $line['recurrence_number'];
        $key = $event_id . ':' . $number;
        $event = pg_event_ticket_move_events(pg_counter_event_wanted($line), array('role' => 0), $event_id)[$event_id] ?? null;
        $kind = $event ? pg_event_ticket_kind(pg_event_ticket_kinds($event_id, $event['product_id']), $line['product_id']) : null;

        if (!$kind || !isset(pg_event_ticket_move_windows($event, $now)[$number])) {
            $errors[$id] = lang('This date can no longer be sold. Choose another one.');
            continue;
        }

        if (!array_key_exists($key, $spots)) {
            $spots[$key] = pg_event_ticket_move_spots($event, $number);
        }

        $can = pg_event_kind_take($taken, $pieces, $key, $kind, $line['quantity'], $spots[$key], pg_event_kind_left($kind, $event_id, $number));
        $standing[$id] = array($key, $kind['places'], (int) $line['quantity']);

        if ($can < (int) $line['quantity']) {
            $errors[$id] = ($can < 1) ? lang('This date is full. Choose another one.')
                : lang(array('string' => 'Tickets left on this date: {var:1}. Lower the quantity or choose another date.', 'vars' => array($can)));
        }
    }

    foreach ($complete ? pg_event_kind_lines_alone($standing) : array() as $id) {
        $errors += array($id => lang(array('string' => '{var:1} can only be reserved together with another ticket for the same date.',
            'vars' => array(local_sale_product_label(array_column($dated, null, 'id')[$id])))));
    }

    return $errors;
}

/**
 * Why a dated line cannot hold more pieces, '' when it can or has no date.
 *
 * @param int $order_id
 * @param int $line_id
 * @param int $quantity
 * @return string
 */
function pg_counter_event_quantity_error($order_id, $line_id, $quantity)
{
    $lines = pg_counter_event_cart($order_id);

    if ((int) ($lines[$line_id]['calendar_event_id'] ?? 0) <= 0) {
        return '';
    }

    $lines[$line_id]['quantity'] = (int) $quantity;

    return pg_counter_event_last($lines, $line_id);
}

/**
 * What is wrong with one line's date once the cart's other lines took their
 * places: the line that is being changed is told, not a later one.
 *
 * @param array $lines pg_counter_event_cart()
 * @param int   $line_id
 * @return string
 */
function pg_counter_event_last(array $lines, $line_id)
{
    $line = $lines[$line_id];
    unset($lines[$line_id]);

    return pg_counter_event_errors(array_merge(array_values($lines), array($line)), false, time())[$line_id] ?? '';
}

/**
 * Gives a line its date, or takes it off where the product is sold without
 * one too. A line of the same ticket on that date already takes its pieces;
 * a date without room for them says how many more it has.
 *
 * @param int   $line_id
 * @param mixed $value "event-number", '' for no date
 * @return array local_sale_ok() or local_sale_fail()
 */
function pg_counter_event_set($line_id, $value)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');

    $order_id = local_sale_order_id();
    $line_id = (int) $line_id;
    $lines = pg_counter_event_cart($order_id);

    if (!isset($lines[$line_id])) {
        return local_sale_fail(lang('That line is no longer in the cart.'));
    }

    $line = $lines[$line_id];
    $date = ($value === '') ? array(0, 0) : pg_event_ticket_move_date($value);
    $event = pg_event_ticket_sold_by(array($line['product_id']))[(int) $line['product_id']] ?? null;

    if (($date === null) || (($value === '') && !empty($event['only']))) {
        return local_sale_fail(lang('Choose the date of this ticket.'), array('level' => 'warning'));
    }

    $same = 0;
    $joined = (int) $line['quantity'];

    foreach ($lines as $id => $other) {
        if (($id !== $line_id) && ((int) $other['added_by_offer'] === 0) && ((int) $line['added_by_offer'] === 0) && ((int) $other['product_id'] === (int) $line['product_id'])
            && ((int) $other['calendar_event_id'] === $date[0]) && ((int) $other['recurrence_number'] === $date[1])) {
            $same = $id;
            $joined += (int) $other['quantity'];
        }
    }

    $lines[$line_id] = array('calendar_event_id' => $date[0], 'recurrence_number' => $date[1]) + $line;
    $error = ($joined > 9999) ? local_sale_add_qty_error($joined, 0) : pg_counter_event_last($lines, $line_id);

    if ($error !== '') {
        return local_sale_fail($error, array('level' => 'warning'));
    }

    if ($same > 0) {
        db_q("DELETE FROM order_items WHERE (id = ?) AND (order_id = ?)", array((string) $same, (string) $order_id));
    }

    db_q("UPDATE order_items SET calendar_event_id = ?, recurrence_number = ?, quantity = ? WHERE (id = ?) AND (order_id = ?)",
        array((string) $date[0], (string) $date[1], (string) $joined, (string) $line_id, (string) $order_id));

    return local_sale_ok('', array('line_id' => $line_id));
}

/**
 * Takes the locks of the dates a sale's lines take places of, in one order,
 * so that what is checked is still free when it is taken. A site's checkout
 * takes the same locks one at a time (pg_reservation_spots_write()).
 *
 * @param array $lines
 * @return string[]|null the locks, null when one was not had in time; those
 *                       had meanwhile are given back
 */
function pg_counter_event_lock(array $lines)
{
    $names = array();

    foreach ($lines as $line) {
        if ((int) ($line['calendar_event_id'] ?? 0) > 0) {
            $names[] = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $line['calendar_event_id'], $line['recurrence_number']);
        }
    }

    $names = array_unique($names);
    sort($names);
    $held = array();

    foreach ($names as $name) {
        if ((int) db_value("SELECT GET_LOCK('" . $name . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") !== 1) {
            pg_counter_event_unlock($held);

            return null;
        }

        $held[] = $name;
    }

    return $held;
}

/**
 * Gives the locks of pg_counter_event_lock() back.
 *
 * @param string[] $names
 */
function pg_counter_event_unlock(array $names)
{
    foreach ($names as $name) {
        db_value("SELECT RELEASE_LOCK('" . $name . "')");
    }
}

/**
 * The date of a cart line under its name, with the button that picks one.
 *
 * @param array  $line
 * @param array  $sold  pg_counter_event_sold() of the cart's products
 * @param string $label the line's name, plain text
 * @return string HTML, '' for a product no event sells
 */
function pg_counter_event_line_html(array $line, array $sold, $label)
{
    $event_id = (int) ($line['calendar_event_id'] ?? 0);
    $event = $sold[(int) $line['product_id']] ?? null;

    if (($event_id <= 0) && ($event === null)) {
        return '';
    }

    if ($event_id > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
        $reserved = pg_calendar_event_order_line($event_id, (int) $line['recurrence_number']);
        $text = h(trim($reserved['name'] . ' ' . html_entity_decode(strip_tags($reserved['date_and_time_range']), ENT_QUOTES, 'UTF-8')));
        $button = lang('Change the date');
    } else {
        $text = $event['only'] ? '<span class="fg-emphasis-danger">' . h(lang('No date chosen')) . '</span>' : h(lang('Without a date'));
        $button = lang('Choose a date');
    }

    return '<span class="pg-sale-psub d-block">' . $text . '</span>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit my-2" data-sale-date="' . (int) $line['id'] . '" aria-label="' . h($button . ': ' . $label) . '">'
        . '<i class="bi bi-calendar-event" aria-hidden="true"></i>' . h($button) . '</button>';
}

/**
 * What the date window shows for a line: the ticket, the first day of the
 * list and the dates with the places the cart's other lines leave.
 *
 * @param int   $line_id
 * @param mixed $from  YYYY-MM-DD
 * @param mixed $limit
 * @return array ok and html, or message
 */
function pg_counter_event_window($line_id, $from, $limit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');

    $lines = pg_counter_event_cart(local_sale_order_id());
    $line = $lines[(int) $line_id] ?? null;
    unset($lines[(int) $line_id]);

    if ($line === null) {
        return array('ok' => false, 'message' => lang('That line is no longer in the cart.'));
    }

    $now = time();
    $today = date('Y-m-d', $now);
    $from = pg_event_ticket_move_from($from, $today);
    $limit = max(PG_EVENT_TICKET_MOVE_PAGE, min(PG_EVENT_TICKET_MOVE_MOST, is_string($limit) ? (int) $limit : 0));
    $event = pg_event_ticket_sold_by(array($line['product_id']))[(int) $line['product_id']] ?? array('only' => true);
    $name = (string) db_value("SELECT " . pg_order_line_name_sql() . " FROM order_items LEFT JOIN products ON products.id = order_items.product_id WHERE order_items.id = '" . (int) $line_id . "'");
    $without = $event['only'] ? '' : '<div class="pg-dc-row mb-4"><input type="radio" class="radio" name="pg_ticket_move_to" id="pg_sale_date_none" value="" data-tm-date>'
        . '<label for="pg_sale_date_none">' . h(lang('Without a date')) . '</label></div>';

    return array('ok' => true, 'html' => '<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3"><strong class="text-break">' . (int) $line['quantity'] . ' × ' . h($name) . '</strong>'
        . '<div><label class="pg-field-label" for="pg_sale_date_from">' . h(lang('From day')) . '</label>'
        . '<input type="date" class="pg-input" id="pg_sale_date_from" min="' . h($today) . '" value="' . h($from) . '" autocomplete="off" data-pg-date></div></div>'
        . $without . '<div role="radiogroup" aria-labelledby="pg_sale_date_title">' . pg_event_ticket_move_dates_html(array('beside' => $lines) + pg_counter_event_wanted($line), array('role' => 0), $from, $limit, $now, true) . '</div>');
}

/**
 * The window that picks a line's date (add_order.js fills it).
 *
 * @return string HTML
 */
function pg_counter_event_dialog()
{
    return '<dialog class="dialog pg-dialog-centered" id="pg_sale_date" aria-labelledby="pg_sale_date_title">'
        . '<div class="dialog-header"><h5 class="dialog-title" id="pg_sale_date_title">' . h(lang('Choose a date')) . '</h5>'
        . '<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button></div>'
        . '<div class="dialog-body"><div class="alert theme-danger" role="alert" id="pg_sale_date_error" hidden></div><div id="pg_sale_date_body"></div></div>'
        . '<div class="dialog-footer"><button type="button" class="pg-button pg-button-ghost no-submit" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>'
        . '<button type="button" class="pg-button pg-button-fill no-submit" id="pg_sale_date_go" disabled>' . h(lang('Use this date')) . '</button></div></dialog>' . pg_fields_script();
}

/**
 * The link to the tickets a completed sale made: a counter sale mails none.
 *
 * @param int $order_id
 * @return string HTML, '' for a sale without tickets
 */
function pg_counter_event_tickets_link($order_id)
{
    if (!pg_event_tickets_on() || ((int) db_value("SELECT id FROM event_tickets WHERE order_id = '" . (int) $order_id . "' LIMIT 1") <= 0)) {
        return '';
    }

    $url = pg_event_tickets_url($order_id);

    return ($url === '') ? '' : '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '" target="_blank" rel="noopener"><i class="bi bi-ticket-perforated" aria-hidden="true"></i>' . h(lang('Tickets')) . '</a>';
}
