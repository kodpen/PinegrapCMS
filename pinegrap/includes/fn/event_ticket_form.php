<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reserve form of a calendar event that sells several kinds of ticket
 * (includes/fn/event_ticket_kinds.php): a row a kind with its price and a
 * quantity, the places left under them and one Reserve button, on the classic
 * and the designed event page; what reserve_calendar_event.php takes from it;
 * and an order's lines by kind for its tickets mail and its page.
 *
 * An event that sells one product never comes here.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

/** Seconds in which the same tickets asked again are the same press. */
const PG_EVENT_TICKET_REPEAT_SECONDS = 10;

/**
 * Whether an event's page lists kinds with a quantity each.
 *
 * @param int $event_id
 * @return bool
 */
function pg_event_ticket_form_on($event_id)
{
    return count(pg_event_ticket_kinds($event_id, 0)) > 1;
}

/**
 * The rows of the form: what each kind on sale can still sell on a date. A
 * kind that takes no place is full once no other can be bought. Pure.
 *
 * @param array    $kinds    pg_event_ticket_kinds()
 * @param array    $products product id => products row
 * @param int|null $spots    the date's places left, null for no limit
 * @param array    $left     product id => pg_event_kind_left()
 * @return array product id => product_id, places, kind_left, title, state
 *               (open, full, out), most (the pieces it can sell, null for no
 *               limit) and product
 */
function pg_event_ticket_form_rows(array $kinds, array $products, $spots, array $left)
{
    $rows = array();
    $open = false;

    foreach ($kinds as $kind) {
        $id = $kind['product_id'];
        $product = $products[$id] ?? null;

        if (!$kind['sold'] || !$product) {
            continue;
        }

        $places = (($spots !== null) && ($kind['places'] > 0)) ? (int) floor(max(0, (int) $spots) / $kind['places']) : null;
        $kind_left = $left[$id] ?? null;
        $stock = pg_event_ticket_product_stock($product);
        $limits = array_filter(array($places, $kind_left, $stock), 'is_int');
        $title = trim((string) ($product['short_description'] ?? ''));
        $rows[$id] = array(
            'product_id' => $id,
            'places'     => $kind['places'],
            'kind_left'  => $kind_left,
            'title'      => (string) pg_tr_data_text(($title !== '') ? $title : trim((string) ($product['name'] ?? ''))),
            'state'      => (($places === 0) || ($kind_left === 0)) ? 'full' : (($stock === 0) ? 'out' : 'open'),
            'most'       => $limits ? min($limits) : null,
            'product'    => $product);
        $open = $open || (($kind['places'] > 0) && ($rows[$id]['state'] === 'open'));
    }

    foreach ($rows as $id => $row) {
        if (!$open && ($row['places'] < 1) && ($row['state'] === 'open')) {
            $rows[$id]['state'] = 'full';
        }
    }

    return $rows;
}

/**
 * pg_event_ticket_form_rows() of an event's date, read now.
 *
 * @param array $event      get_calendar_event()
 * @param mixed $recurrence the occurrence shown
 * @return array
 */
function pg_event_ticket_form_read(array $event, $recurrence)
{
    $kinds = pg_event_ticket_kinds($event['id'], 0);
    $date = pg_stock_notify_event_date($event, $recurrence);
    $left = array();
    $products = array();

    pg_event_ticket_kinds_prime(array($event['id']));

    foreach ($kinds as $kind) {
        $left[$kind['product_id']] = pg_event_kind_left($kind, $event['id'], $date);
    }

    foreach ((array) db_items(
        "SELECT id, name, short_description, price, selection_type, form, form_quantity_type, gift_card, maximum_quantity,
            inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder
        FROM products
        WHERE (id IN (" . implode(',', array_column($kinds, 'product_id')) . ")) AND (enabled = '1')") as $row) {
        $row['short_description'] = pg_tr_data_text((string) $row['short_description']);
        $products[(int) $row['id']] = $row;
    }

    return pg_event_ticket_form_rows($kinds, $products, ((int) $event['limit_reservations'] === 1) ? (int) $event['number_of_remaining_spots'] : null, $left);
}

/**
 * The tickets asked for by a posted form: product id => pieces, null for a
 * box that holds no whole number; kinds left at none are not among them. A
 * form without the boxes (a page opened before the event had kinds) asks for
 * one of the kind offered, as its button did. Pure.
 *
 * @param mixed      $posted  the field ticket_quantity
 * @param array      $rows    pg_event_ticket_form_rows()
 * @param int        $offered the product of get_calendar_event()
 * @param array|null $separators pg_cart_posted_quantity()
 * @return array
 */
function pg_event_ticket_form_asked($posted, array $rows, $offered, $separators = null)
{
    if (!is_array($posted)) {
        return array((int) $offered => 1);
    }

    $asked = array();

    foreach ($posted as $id => $value) {
        $pieces = (is_string($value) && (trim($value) === '')) ? 0 : pg_cart_posted_quantity($value, $separators);

        if ($pieces !== 0) {
            $asked[(int) $id] = $pieces;
        }
    }

    // In the order of the kinds, which is the order of the cart's lines; a
    // product that is no kind stays last and is refused.
    return array_intersect_key(array_replace($rows, $asked), $asked);
}

/**
 * Why the tickets asked for cannot be put in the cart, beside those of the
 * date the cart holds already; '' when they can. Nothing is cut: the visitor
 * reads what is left and chooses again. Pure but for lang().
 *
 * @param array    $asked pg_event_ticket_form_asked()
 * @param array    $rows  pg_event_ticket_form_rows()
 * @param array    $held  product id => pieces of the date in the cart
 * @param array    $kinds pg_event_ticket_kinds()
 * @param int|null $spots the date's places left, null for no limit
 * @return string plain text
 */
function pg_event_ticket_form_problem(array $asked, array $rows, array $held, array $kinds, $spots)
{
    if (!$asked) {
        return lang('Choose at least one ticket.');
    }

    if (in_array(null, $asked, true)) {
        return lang('Please enter a valid quantity.');
    }

    $taken = $pieces = array();
    $lines = array();
    $in_cart = false;

    foreach ($held as $id => $count) {
        $kind = pg_event_ticket_kind($kinds, $id);

        if ($kind) {
            $in_cart = $in_cart || ($count > 0);
            pg_event_kind_take($taken, $pieces, 'date', $kind, $count, null, null);
            $lines[-$id] = array('date', $kind['places'], (int) $count);
        }
    }

    foreach ($asked as $id => $count) {
        if (!isset($rows[$id])) {
            return lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.');
        }

        $row = $rows[$id];
        $lines[$id] = array('date', $row['places'], $count);

        if ($row['state'] !== 'open') {
            return ($row['state'] === 'full')
                ? lang(array('string' => 'Sorry, {var:1} is full for this date.', 'vars' => array($row['title'])))
                : lang(array('string' => 'Sorry, {var:1} is out of stock.', 'vars' => array($row['title'])));
        }

        $mine = (int) ($held[$id] ?? 0);
        $stock = pg_event_ticket_product_stock($row['product']);
        $of_kind = array_filter(array($row['kind_left'], $stock), 'is_int');
        $places_before = $taken['date'] ?? 0;
        $after_cart = $in_cart ? ' ' . lang('Your cart already holds tickets for this date.') : '';

        if ($of_kind && ($mine + $count > min($of_kind))) {
            return lang(array('string' => 'Sorry, only {var:1} of {var:2} can still be reserved for this date.', 'vars' => array((string) min($of_kind), $row['title']))) . $after_cart;
        }

        if (pg_event_kind_take($taken, $pieces, 'date', $row, $count, $spots, null) < $count) {
            return lang(array('string' => 'Sorry, only {var:1} places are left for this date and your tickets take {var:2}.', 'vars' => array((string) (int) $spots, (string) ($places_before + ($count * $row['places']))))) . $after_cart;
        }

        $refusal = pg_line_quantity_refusal_text($row['product'], $mine + $count, 'cart');

        if ($refusal !== '') {
            return $refusal;
        }
    }

    $alone = array_intersect(pg_event_kind_lines_alone($lines), array_keys($asked));

    return $alone
        ? lang(array('string' => '{var:1} can only be reserved together with another ticket for the same date.', 'vars' => array($rows[reset($alone)]['title'])))
        : '';
}

/**
 * Whether these tickets were put in the cart a moment ago by the same press:
 * a button pressed twice, or a post sent again. Pure.
 *
 * @param mixed $last what was put in: cart, event, date, asked, at
 * @param array $now  the same of this post
 * @param array $held the tickets of the date the cart holds
 * @return bool
 */
function pg_event_ticket_form_repeated($last, array $now, array $held)
{
    if (!is_array($last) || ((int) $now['cart'] <= 0) || ((int) $now['at'] - (int) ($last['at'] ?? 0) > PG_EVENT_TICKET_REPEAT_SECONDS)) {
        return false;
    }

    foreach (array('cart', 'event', 'date', 'asked') as $key) {
        if (($last[$key] ?? null) != $now[$key]) {
            return false;
        }
    }

    foreach ($now['asked'] as $id => $count) {
        if (($held[$id] ?? 0) < $count) {
            return false;
        }
    }

    return true;
}

/**
 * Puts the tickets a posted form asks for in the visitor's cart, a line a
 * kind: all of them or none.
 *
 * @param array $event      get_calendar_event()
 * @param mixed $recurrence the occurrence posted
 * @param mixed $posted     the field ticket_quantity
 * @return string '' when they are in the cart, else what the visitor reads
 *                (plain text)
 */
function pg_event_ticket_form_add(array $event, $recurrence, $posted)
{
    $date = pg_stock_notify_event_date($event, $recurrence);
    $rows = pg_event_ticket_form_read($event, $recurrence);
    $asked = pg_event_ticket_form_asked($posted, $rows, $event['product_id']);
    $held = array();

    foreach ((array) db_items(
        "SELECT product_id, SUM(quantity) AS pieces
        FROM order_items
        WHERE (order_id = '" . (int) ($_SESSION['ecommerce']['order_id'] ?? 0) . "') AND (order_id > 0)
            AND (calendar_event_id = '" . (int) $event['id'] . "') AND (recurrence_number = '" . $date . "')" . pg_order_item_active_sql() . "
        GROUP BY product_id") as $row) {
        $held[(int) $row['product_id']] = (int) $row['pieces'];
    }

    $press = array('cart' => (int) ($_SESSION['ecommerce']['order_id'] ?? 0), 'event' => (int) $event['id'], 'date' => $date, 'asked' => $asked, 'at' => time());

    if (pg_event_ticket_form_repeated($_SESSION['ecommerce']['last_tickets'] ?? null, $press, $held)) {
        return '';
    }

    $problem = pg_event_ticket_form_problem($asked, $rows, $held, pg_event_ticket_kinds($event['id'], 0),
        ((int) $event['limit_reservations'] === 1) ? (int) $event['number_of_remaining_spots'] : null);

    if ($problem !== '') {
        return $problem;
    }

    // Nothing is sold while the shop's prices are carried over to another base currency.
    if (pg_base_move_sale_held()) {
        return pg_base_move_sale_text();
    }

    initialize_order();

    foreach ($asked as $id => $count) {
        if (add_order_item($id, $count, 0, '', '', $event['id'], $date) === false) {
            $refusal = pg_line_quantity_refusal_take();

            return ($refusal !== '') ? $refusal : lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.');
        }
    }

    $press['cart'] = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $_SESSION['ecommerce']['last_tickets'] = $press;

    return '';
}

/**
 * What a row says beside its name: the places it takes when that is not one,
 * and what its most per date leaves. Pure but for lang().
 *
 * @param array $row a pg_event_ticket_form_rows() row
 * @return string[] plain text
 */
function pg_event_ticket_form_notes(array $row)
{
    $notes = array();

    if ($row['places'] < 1) {
        $notes[] = lang('Only together with another ticket');
    } elseif ($row['places'] > 1) {
        $notes[] = lang(array('string' => 'Takes {var:1} places', 'vars' => array((string) $row['places'])));
    }

    if (($row['state'] === 'open') && ($row['kind_left'] !== null)) {
        $notes[] = lang(array('string' => '{var:1} left', 'vars' => array((string) $row['most'])));
    }

    return $notes;
}

/**
 * The form. A date nothing can be bought on lists its kinds without a
 * button. The layout stands on inline styles, so it holds on a classic theme
 * without Bootstrap. Pure but for lang().
 *
 * @param array    $rows   pg_event_ticket_form_rows(), each with price (HTML)
 * @param int|null $spots  the date's places left, null for no limit
 * @param array    $values product id => what the box holds
 * @param array    $form   action, token (HTML), send_to, page_id, event_id,
 *                         recurrence, label, classic (the classic page's
 *                         button and boxes), waiting (the id of the waiting
 *                         line under the form, '' for none)
 * @return string
 */
function pg_event_ticket_form_html(array $rows, $spots, array $values, array $form)
{
    $states = array_column($rows, 'state');
    $open = in_array('open', $states, true);
    $button = $form['classic'] ? 'software_input_submit_secondary' : 'btn btn-outline-secondary';
    // A classic theme gives every button the width of a main one.
    $step = $form['classic'] ? ' style="flex:0 0 auto;width:2.75rem;min-width:0;height:auto;margin:0;padding:.5rem 0"' : '';
    $list = '';

    foreach ($rows as $row) {
        $field = 'pg-kind-' . (int) $form['event_id'] . '-' . (int) $form['recurrence'] . '-' . $row['product_id'];
        $notes = implode(' · ', array_map('h', pg_event_ticket_form_notes($row)));
        $about = $row['price'] . ((($row['price'] !== '') && ($notes !== '')) ? ' · ' : '') . $notes;

        if ($row['state'] === 'open') {
            $end = '<span class="input-group flex-nowrap pg-qty-stepper" style="display:inline-flex;width:9rem;margin-inline-start:auto">'
                . '<button type="button" class="' . $button . '" data-pg-qty-action="dec" aria-label="' . h(lang(array('string' => 'One fewer: {var:1}', 'vars' => array($row['title'])))) . '"' . $step . '>&minus;</button>'
                . '<input type="text" inputmode="numeric" autocomplete="off" maxlength="9" id="' . $field . '" name="ticket_quantity[' . $row['product_id'] . ']" value="' . h($values[$row['product_id']] ?? '0') . '"'
                . (($row['most'] !== null) ? ' max="' . $row['most'] . '"' : '')
                . ' aria-label="' . h(pg_sw_quantity_label($row['title'])) . '" aria-describedby="' . $field . '-about"'
                . ' class="' . ($form['classic'] ? 'software_input_text' : 'form-control') . '" style="text-align:center;min-width:3rem;width:3rem;flex:1 1 auto' . ($form['classic'] ? ';height:auto;margin:0;padding:.5rem 0' : '') . '">'
                . '<button type="button" class="' . $button . '" data-pg-qty-action="inc" aria-label="' . h(lang(array('string' => 'One more: {var:1}', 'vars' => array($row['title'])))) . '"' . $step . '>+</button></span>';
        } else {
            // "Full" alone is a width or a file in other languages.
            $end = '<span style="text-align:end;margin-inline-start:auto"><strong>' . h(($row['state'] === 'out') ? lang('Out of stock') : (lang(array('string' => 'Full (no places left)', 'if_known' => true)) ?? lang('Full'))) . '</strong>'
                . ((($row['state'] === 'full') && ($row['places'] > 0) && ($form['waiting'] !== ''))
                    ? '<br><a href="#' . h($form['waiting']) . '">' . h(lang('Tell me when a place frees')) . '</a>' : '')
                . '</span>';
        }

        $list .= '<li style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem 1rem;padding:.75rem 0;border-bottom:1px solid rgba(128,128,128,.35)">'
            . '<span style="flex:1 1 11rem;min-width:0;overflow-wrap:anywhere"><strong>' . h($row['title']) . '</strong>'
            . '<span id="' . $field . '-about" style="display:block">' . $about . '</span></span>'
            . $end . '</li>';
    }

    $html = '<ul class="pg-ticket-kinds" aria-label="' . h(lang('Tickets')) . '" style="list-style:none;margin:0 0 .75rem;padding:0;max-width:36rem">' . $list . '</ul>';

    if (!$open) {
        return $html;
    }

    return '<form action="' . h($form['action']) . '" method="post" class="pg-ticket-form" style="margin:0"' . pg_form_values_mark('cart') . '>'
        . $form['token']
        . '<input type="hidden" name="send_to" value="' . h($form['send_to']) . '">'
        . '<input type="hidden" name="page_id" value="' . (int) $form['page_id'] . '">'
        . '<input type="hidden" name="calendar_event_id" value="' . (int) $form['event_id'] . '">'
        . '<input type="hidden" name="recurrence_number" value="' . (int) $form['recurrence'] . '">'
        . '<input type="hidden" name="require_cookies" value="true">'
        . $html
        . (($spots !== null) ? '<p>' . h(((int) $spots === 1) ? lang('1 place left') : lang(array('string' => '{var:1} places left', 'vars' => array((string) (int) $spots)))) . '</p>' : '')
        . '<button type="submit" class="' . ($form['classic'] ? 'software_input_submit_primary submit_button' : 'btn btn-primary') . '">' . h($form['label']) . '</button>'
        . '</form>';
}

/**
 * The form of an event's date as its page draws it, with the waiting line of
 * the kinds that are full under it; '' for an event with one product, whose
 * page draws its own button, and while the shop is off.
 *
 * @param array  $event      get_calendar_event(), of a date that is on sale
 * @param mixed  $recurrence the occurrence shown
 * @param int    $page_id    the page drawn
 * @param string $send_to    the page to come back to
 * @param bool   $classic    the classic event page
 * @return string
 */
function pg_event_ticket_form(array $event, $recurrence, $page_id, $send_to, $classic = false)
{
    if (!pg_event_ticket_form_on($event['id']) || pg_shop_off()) {
        return '';
    }

    $rows = pg_event_ticket_form_read($event, $recurrence);

    if (!$rows) {
        return '';
    }

    pg_market_prices_read(array_keys($rows));
    $offers = get_discounted_product_prices();
    $full = array();
    $open = array();

    foreach ($rows as $id => $row) {
        $offer = $offers[$id] ?? null;
        $rows[$id]['price'] = ((string) $row['product']['selection_type'] === 'donation') ? ''
            : (((int) $row['product']['price'] === 0) ? h(lang('Free')) : pg_product_price_output($id, $row['product']['price'], $offer !== null, ($offer !== null) ? $offer : '', 'html'));

        if (($row['state'] === 'full') && ($row['places'] > 0)) {
            $full[$id] = $row['title'];
        } elseif ($row['state'] === 'open') {
            $open[] = $id;
        }
    }

    // What a refused form held is shown again once.
    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    $liveform = new liveform('reserve_calendar_event', $event['id']);
    $values = $liveform->get_field_value('ticket_quantity');

    if (is_array($values)) {
        $values = array_filter($values, 'is_string');
        $liveform->assign_field_value('ticket_quantity', '');
    } else {
        $values = (count($open) === 1) ? array($open[0] => '1') : array();
    }

    $waiting = pg_stock_notify_event_line($event, (int) $recurrence, $page_id, $send_to, $full);
    $html = pg_event_ticket_form_html($rows, ((int) $event['limit_reservations'] === 1) ? (int) $event['number_of_remaining_spots'] : null, $values, array(
        'action'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/reserve_calendar_event.php',
        'token'      => get_token_field(),
        'send_to'    => $send_to,
        'page_id'    => $page_id,
        'event_id'   => $event['id'],
        'recurrence' => $recurrence,
        'label'      => ((string) $event['reserve_button_label'] !== '') ? $event['reserve_button_label'] : lang('Reserve'),
        'classic'    => $classic,
        'waiting'    => ($waiting !== '') ? 'pg-waiting-' . (int) $event['id'] : ''));

    pg_widget_load('cart');
    // In a row of buttons the list takes a line of its own.
    return '<style>:has(>.pg-ticket-block){flex-basis:100%;min-width:0}</style><div class="pg-ticket-block" style="width:100%">' . $html . $waiting . _pg_qty_stepper_inline_js() . '</div>';
}

/**
 * How many people a ticket admits, in the words of the door.
 *
 * @param array $ticket calendar_event_id, product_id
 * @return string
 */
function pg_event_ticket_admits_text(array $ticket)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_day.php');

    return pg_check_in_admits_text($ticket);
}

/**
 * The reservation lines written with their kind. Pure but for $form_on.
 *
 * @param array    $rows    lines with calendar_event_id
 * @param callable $form_on whether an event has several kinds
 * @param bool     $whole   every line, once one of them is of such an event
 * @return array the rows, their keys kept
 */
function pg_event_ticket_lines_named(array $rows, callable $form_on, $whole)
{
    $named = array_filter($rows, function ($row) use ($form_on) {
        return $form_on($row['calendar_event_id']);
    });

    return ($whole && $named) ? $rows : $named;
}

/**
 * An order's reservation lines of events with several kinds, each naming its
 * kind and pieces: "2 × Adult: Entry 10:00, Saturday 6 February 2027 10:00 -
 * 10:30". Lines of an event with one product are not among them.
 *
 * @param int  $order_id
 * @param bool $whole    beside a count of the order's tickets: once an event
 *                       with several kinds is among them, every line is
 *                       written, so that the lines add up to the count
 * @return array order item id => plain text
 */
function pg_event_ticket_order_lines($order_id, $whole = false)
{
    $lines = array();

    if (!defined('CALENDARS') || !CALENDARS || !pg_event_ticket_kinds_ready()) {
        return $lines;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_reserved_events.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

    $rows = array_column((array) db_items(
        "SELECT order_items.id, order_items.calendar_event_id, order_items.recurrence_number, order_items.quantity, " . pg_order_line_name_sql() . " AS title
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.calendar_event_id > 0)" . pg_order_item_active_sql() . "
        ORDER BY order_items.id"), null, 'id');

    foreach (pg_event_ticket_lines_named($rows, 'pg_event_ticket_form_on', $whole) as $row) {
        $row['calendar_event'] = pg_calendar_event_order_line((int) $row['calendar_event_id'], (int) $row['recurrence_number']);
        $lines[(int) $row['id']] = implode('', pg_reserved_event_lines(array($row)));
    }

    return array_filter($lines, 'strlen');
}
