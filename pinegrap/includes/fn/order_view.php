<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel order screen's card rows (view_order.php): a "label: value" row
 * only when there is a value, the stored address type and country code as
 * the panel names them, the district only when it differs from the city,
 * the requested arrival date as the customer chose it
 * at the checkout, the text of the contact link, the printed order's
 * shipping card (print_order.php), the totals rows of the customer's printed
 * invoice (order_invoice_print.php), and the shipping input the screen and
 * update_order() check (ship and delivery dates, shipped quantity), the
 * column of cards the screen stacks, and the order lines under them; the
 * side panel's address block, its "Same as the shipping address" check, the
 * count of the contact's orders and the rows of its label and value lists;
 * the lines whose pre-order is not out.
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
// Which transfers count as not arrived; the order list reads it too.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_payment_known.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_part_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');

/**
 * One row of an order card: the label, the value on the right.
 * Nothing when the value is empty: a row with no value says nothing and only
 * makes the card longer.
 *
 * @param string $label      the label text, ready to print
 * @param string $value_html the value: escaped text, or markup the caller built
 * @param bool   $wide       an address line: the value emphasised, at the
 *                           right edge as every other row
 * @return string
 */
function pg_order_view_row($label, $value_html, $wide = false)
{
    $value_html = trim((string) $value_html);

    if ($value_html === '') {
        return '';
    }

    if ($wide) {
        return '<div class="d-flex justify-content-between gap-3">
                                        <span class="translateable fg-secondary">' . $label . '</span>
                                        <span class="text-end text-break fw-medium">' . $value_html . '</span>
                                    </div>';
    }

    // A line, not a two-column grid: a long value takes the room the label
    // leaves instead of wrapping inside half the card.
    return '<div class="d-flex justify-content-between gap-3">
                                        <span class="translateable fg-secondary">' . $label . '</span>
                                        <span class="text-end text-break">' . $value_html . '</span>
                                    </div>';
}

/**
 * A card without the outer margin it was printed with (mt-5 to keep its
 * distance from the card above, mb-7 on the ERP documents card): in a stack
 * or a grid of the order screen the gap between the cards is the stack's.
 * Only the card's own opening tag is touched.
 *
 * @param string $card card markup
 * @return string trimmed markup, '' for an empty card
 */
function pg_order_view_card_flush($card)
{
    $card = trim((string) $card);
    if ($card === '') {
        return '';
    }

    return preg_replace_callback('/^<[a-z]+\b[^>]*>/i', function ($tag) {
        return preg_replace_callback('/\bclass="([^"]*)"/', function ($class) {
            $kept = array_diff(preg_split('/\s+/', trim($class[1])), array('mt-5', 'mb-7', ''));

            return 'class="' . implode(' ', $kept) . '"';
        }, $tag[0], 1);
    }, $card, 1);
}

/**
 * The later cards of the order screen (Returns, Legal Documents, Profit...):
 * two across from xl, and from md while the side panel is not beside them;
 * one column in the 8/12 form column of a 1024 px screen, where half of it
 * is too narrow for a label and its value side by side. Empty cards take no
 * place.
 *
 * @param array $cards card markup in order; empty strings are skipped
 * @return string the row, or '' when no card has content
 */
function pg_order_view_card_grid($cards)
{
    $html = '';
    foreach ((array) $cards as $card) {
        $card = pg_order_view_card_flush($card);
        if ($card !== '') {
            $html .= '<div class="col-12 md:col-6 lg:col-12 xl:col-6">' . $card . '</div>';
        }
    }

    return ($html === '') ? '' : '<div class="row g-7">' . $html . '</div>';
}

/**
 * A card printed with its own hidden form after it (the ERP documents card,
 * whose buttons name the form by id) cut in two: the card, which can stand
 * inside the screen's form, and the forms, printed after it, since a form
 * inside a form is dropped by the browser.
 *
 * @param string $html the card and its forms
 * @return array array(card markup, forms markup)
 */
function pg_order_view_split_forms($html)
{
    $html = (string) $html;
    $at = stripos($html, '<form');
    if ($at === false) {
        return array(trim($html), '');
    }

    return array(trim(substr($html, 0, $at)), trim(substr($html, $at)));
}

/**
 * One fact of an order line (quantity, price, a custom product field...):
 * the caption above, the value under it, in the line's grid of facts.
 * Nothing when the value is empty, as pg_order_view_row().
 *
 * @param string $label      the caption, ready to print
 * @param string $value_html the value: escaped text, or markup the caller built
 * @param string $for        the id of the field the value holds, so the
 *                           caption names it (the shipped quantity)
 * @param bool   $strong     the line's total, set off from the other facts
 * @return string
 */
function pg_order_view_line_fact($label, $value_html, $for = '', $strong = false)
{
    $value_html = trim((string) $value_html);

    if ($value_html === '') {
        return '';
    }

    $caption = ($for !== '')
        ? '<label class="d-block small fg-secondary" for="' . h($for) . '">' . $label . '</label>'
        : '<div class="small fg-secondary">' . $label . '</div>';

    return '<div class="order-line-fact">' . $caption . '<div class="text-break' . ($strong ? ' fw-semibold' : '') . '">' . $value_html . '</div></div>';
}

/**
 * The lines of a placed order whose goods are not out yet: sold on pre-order,
 * the day still to come and not sent ahead of it. The day is the product's
 * own, so it follows one that was moved. A line given back whole waits for
 * nothing.
 *
 * @param int  $order_id
 * @param bool $counter only the lines with no address, as a counter sale's:
 *                      no pack tells of those (pg_pack_order_view_states())
 * @return array order_items.id => pg_preorder_text(), plain text
 */
function pg_order_view_preorders($order_id, $counter = false)
{
    if (!pg_preorder_address_ready()) {
        return array();
    }

    $notes = array();
    $lines = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.quantity, order_items.shipped_quantity, " . pg_preorder_line_day_sql() . " AS day, " . pg_preorder_ships_sql('products') . " AS preorder_ships
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id AND orders.status IN ('complete', 'exported')
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "'" . ($counter ? " AND order_items.ship_to_id = 0" : '') . pg_order_item_active_sql() . "
            AND order_items.shipped_quantity < order_items.quantity" . pg_preorder_line_closed_sql() . "
            AND " . pg_preorder_line_waits_sql(pg_preorder_today())) as $line) {
        $lines[(int) $line['id']] = $line;
    }

    if (!$lines) {
        return $notes;
    }

    // A line whose rest was given back waits for nothing. Its shipped quantity
    // is read as typed, whatever parcel its address has.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $refunds = pg_orders_units_refunded(array((int) $order_id))[(int) $order_id] ?? array();
    $now = time();

    foreach ($lines as $id => $line) {
        $units = pg_units_to_send(array('order_date' => $now), array(array('show_shipped_quantity' => 1) + $line + ($refunds[$id] ?? array())), $now, 1)[$id];

        if ($units['to_send'] < 1) {
            continue;
        }

        $notes[$id] = pg_preorder_text(substr((string) $line['day'], 0, 10), pg_preorder_ships($line));
    }

    return $notes;
}

/**
 * A part of a line row's grey line: "label: value", nothing when the value
 * is empty (the payment plan, a custom product field).
 *
 * @param string $label_html the label, ready to print
 * @param string $value_html the value: escaped text, or markup the caller built
 * @return string
 */
function pg_order_view_line_meta_part($label_html, $value_html)
{
    $value_html = trim((string) $value_html);

    if ($value_html === '') {
        return '';
    }

    return $label_html . ': ' . $value_html;
}

/**
 * The calendar event part of a line row's grey line: the event's name and
 * time, and that the date is no longer on the calendar once it is not. The
 * order line keeps only the event's id, so nothing else is left to print of
 * a deleted event; a date taken out of a series still has both.
 *
 * @param array|false $event get_calendar_event(), false for a deleted event
 * @param bool        $gone  pg_calendar_event_date_gone_now()
 * @return string
 */
function pg_order_view_line_event($event, $gone)
{
    $parts = is_array($event) ? array(h($event['name']) . ' ' . $event['date_and_time_range']) : array();

    if ($gone) {
        $parts[] = h(lang('This event date is no longer on the calendar.'));
    }

    return implode(' - ', $parts);
}

/**
 * The "Taken from stock: a of b" part of a line row's grey line, for a line
 * that holds fewer units than it still needs (stock_taken recorded and below
 * them; a back order line too) while its product tracks stock; '' otherwise.
 * Units refunded before they were sent are neither asked nor missed, whether
 * a refund put them back or they had not come in. One that was put back is in
 * both figures, so the larger counts.
 *
 * @param mixed $taken    order_items.stock_taken, null for not recorded
 * @param int   $quantity the line's quantity
 * @param mixed $tracked  products.inventory (1 tracks stock)
 * @param mixed $returned the row's stock_returned
 * @param int   $refunded the units refunded before sending, as
 *                        pg_units_to_send() counts them
 * @return string
 */
function pg_order_view_stock_taken_fact($taken, $quantity, $tracked = true, $returned = 0, $refunded = 0)
{
    $quantity = max(0, (int) $quantity - max(0, (int) $returned, (int) $refunded));

    if (!pg_stock_taken_short($taken, $quantity, $tracked)) {
        return '';
    }

    return pg_order_view_line_meta_part(h(lang('Taken from stock')), h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array((int) $taken, (int) $quantity)))));
}

/**
 * The "Contents" part of a bundle line's grey line: the products the line
 * was sold with (order_item_components), counted for the whole line, so an
 * edit of the bundle since then changes nothing. A component that holds fewer
 * units than the line still needs says how many ("Taken from stock"), as a
 * plain line does. '' for a line that is not a bundle. Pure.
 *
 * @param array $components the line's pg_pick_pack_bundle_components() rows
 * @param int   $quantity   the line's quantity
 * @param bool  $stock      false leaves "Taken from stock" out (a cancelled
 *                          order: its put-back lowered stock_taken)
 * @param int   $refunded   units of the line refunded before sending
 *                          (pg_units_to_send())
 * @return string
 */
function pg_order_view_contents_fact(array $components, $quantity, $stock = true, $refunded = 0)
{
    $parts = array();

    foreach ($components as $component) {
        $each = max(0, (int) ($component['quantity'] ?? 0));
        $units = $each * max(0, (int) $quantity);
        $name = pg_order_part_name($component['short_description'] ?? '', $component['code'] ?? '', 'both');
        $short = $stock ? pg_order_view_stock_taken_fact($component['stock_taken'] ?? null, $units, $component['stock_tracked'] ?? 0, $component['stock_returned'] ?? 0, $each * max(0, (int) $refunded)) : '';
        $parts[] = pg_format_number($units, 0) . ' × ' . h($name) . (($short !== '') ? ' (' . $short . ')' : '');
    }

    return pg_order_view_line_meta_part(h(lang('Contents')), implode(', ', $parts));
}

/**
 * What an order screen asks of every line it draws, read once for the whole
 * order: the components of its bundles and how many gift cards each line has.
 * Its product forms are pg_order_form_parts()'s.
 *
 * @param int $order_id
 * @return array components (order_items.id => pg_pick_pack_bundle_components()
 *               rows) and gift_cards (order_items.id => the highest piece
 *               number); a line with none is left out of each
 */
function pg_order_view_lines_read($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

    $ids = array_map('intval', (array) db_values("SELECT id FROM order_items WHERE order_id = '" . (int) $order_id . "'"));

    return array(
        'components' => pg_pick_pack_bundle_components($ids),
        'gift_cards' => pg_order_view_gift_card_pieces($ids),
    );
}

/**
 * The highest gift card piece stored for each of these order lines.
 *
 * @param int[] $order_item_ids
 * @return array order_items.id => quantity_number; a line with no row is
 *               left out
 */
function pg_order_view_gift_card_pieces(array $order_item_ids)
{
    $ids = array_filter(array_map('intval', $order_item_ids));
    $pieces = array();

    if (!$ids) {
        return $pieces;
    }

    foreach ((array) db_items("SELECT order_item_id, MAX(quantity_number) AS pieces FROM order_item_gift_cards
        WHERE order_item_id IN (" . implode(',', $ids) . ") GROUP BY order_item_id") as $row) {
        $pieces[(int) $row['order_item_id']] = $row['pieces'];
    }

    return $pieces;
}

/**
 * The "Event places: a asked, b free" part of a line row's grey line, for a
 * line that got fewer event places than it asked (places_taken), with the
 * tickets it was issued all the same; '' otherwise. Pure.
 *
 * @param mixed    $taken   order_items.places_taken, null for not recorded
 * @param int      $asked   the line's quantity
 * @param int|null $tickets the line's tickets, null with tickets off
 * @param int      $places  the places a piece of its kind takes
 * @param array    $notes   where places went or came from, as HTML
 *                          (pg_order_view_place_notes())
 * @param mixed    $sold    the places a piece took when it was sold, null
 *                          for not recorded
 * @return string
 */
function pg_order_view_places_taken_fact($taken, $asked, $tickets = null, $places = 1, array $notes = array(), $sold = null)
{
    $asked = (int) $asked * pg_reservation_piece_places($taken, $asked, $places, $sold);

    if (($taken === null) || ($taken === '') || ((int) $taken >= (int) $asked)) {
        return pg_order_view_line_meta_part(h(lang('Event places')), implode('; ', $notes));
    }

    $text = lang(array('string' => '{var:1} asked, {var:2} free', 'vars' => array((int) $asked, (int) $taken)));

    if ($tickets !== null) {
        $text .= '; ' . lang(array('string' => 'tickets issued: {var:1}', 'vars' => array((int) $tickets)));
    }

    return pg_order_view_line_meta_part(h(lang('Event places')), implode('; ', array_merge(array(h($text)), $notes)));
}

/**
 * Where the places of an order's lines went, or came from, after the sale
 * (pg_reservation_cover_write()): the places of one line and one other order
 * summed, in the order they moved. Pure.
 *
 * @param array $rows     the order's audit lines place_passed and
 *                        place_covered: action, after_json
 * @param int[] $standing the ids of the named orders that still exist
 * @return array order item id => list of HTML
 */
function pg_order_view_place_notes(array $rows, array $standing)
{
    $sums = array();

    foreach ($rows as $row) {
        $note = json_decode((string) $row['after_json'], true);

        if (!is_array($note) || !isset($note['order_item'], $note['places'], $note['order'], $note['order_number'])) {
            continue;
        }

        $key = $row['action'] . ':' . (int) $note['order'];
        $line = (int) $note['order_item'];

        if (!isset($sums[$line][$key])) {
            $sums[$line][$key] = array('action' => $row['action'], 'places' => 0, 'order' => (int) $note['order'], 'number' => (string) $note['order_number']);
        }

        $sums[$line][$key]['places'] += (int) $note['places'];
    }

    $notes = array();

    foreach ($sums as $line => $moves) {
        foreach ($moves as $move) {
            if ($move['order'] === 0) {
                $notes[$line][] = h(lang(array('string' => '{var:1} added when the event got more places', 'vars' => array($move['places']))));
                continue;
            }

            $number = '#' . h($move['number']);

            if (in_array($move['order'], $standing, true)) {
                $number = '<a href="view_order.php?id=' . $move['order'] . '">' . $number . '</a>';
            }

            $notes[$line][] = lang(array(
                'string' => ($move['action'] === 'place_passed') ? '{var:1} went to order {var:2}' : '{var:1} came from order {var:2}',
                'vars' => array($move['places'], $number)));
        }
    }

    return $notes;
}

/**
 * The event places part of one line (pg_order_view_places_taken_fact()),
 * from one read of the order's lines whose places are recorded and one of
 * the places that went to or came from other orders.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @return string
 */
function pg_order_view_line_places($order_id, $order_item_id)
{
    static $orders = array();

    $order_id = (int) $order_id;

    if (!isset($orders[$order_id])) {
        $orders[$order_id] = array();

        if (pg_schema_has('order_items', 'places_taken')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
            $notes = pg_audit_ready() ? (array) db_items("SELECT action, after_json FROM audit_log
                WHERE (entity_type = 'order') AND (entity_id = '" . $order_id . "') AND (action IN ('place_passed', 'place_covered'))
                ORDER BY id") : array();

            if ($notes) {
                $named = array_map(function ($row) {
                    return (int) (json_decode((string) $row['after_json'], true)['order'] ?? 0);
                }, $notes);
                $notes = pg_order_view_place_notes($notes, array_map('intval', (array) db_values("SELECT id FROM orders WHERE id IN (" . implode(', ', array_unique($named)) . ")")));
            }

            foreach ($notes as $line_id => $line_notes) {
                $orders[$order_id][$line_id] = pg_order_view_places_taken_fact(null, 0, null, 1, $line_notes);
            }

            $tickets = pg_event_tickets_on() ? "(SELECT COUNT(*) FROM event_tickets WHERE (event_tickets.order_item_id = order_items.id) AND " . pg_event_ticket_unit_stands_sql() . ")" : "NULL";

            foreach ((array) db_items("SELECT order_items.id, order_items.calendar_event_id, order_items.product_id, order_items.quantity, " . pg_order_places_taken_column() . ", " . $tickets . " AS tickets
                FROM order_items
                WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.calendar_event_id > 0) AND (order_items.places_taken IS NOT NULL)") as $line) {
                $orders[$order_id][(int) $line['id']] = pg_order_view_places_taken_fact($line['places_taken'], $line['quantity'], $line['tickets'],
                    pg_event_ticket_piece_places($line['calendar_event_id'], $line['product_id']), $notes[(int) $line['id']] ?? array(), $line['sold_places']);
            }
        }
    }

    return $orders[$order_id][(int) $order_item_id] ?? '';
}

/**
 * Lets a long word (a product code, an answer, an e-mail address) break
 * inside its cell, so it does not push an order's table wider than the
 * window or the mail. Used on the order screens' ready markup, whichever
 * layout printed it. The styles are inline because a mail program loads no
 * stylesheet.
 *
 * Only a word of more than 16 letters is boxed, so an ordinary order is
 * printed as it was. The box keeps a least width: a cell whose text may break
 * anywhere would otherwise shrink to single letters beside a long description.
 *
 * @param string $html ready markup
 * @return string
 */
function pg_order_long_words_breakable($html)
{
    $html = (string) $html;
    $skip = '<!--.*?-->|<(script|style|textarea|select|title)\b.*?</\1\s*>';
    $tag  = '<(?:"[^"]*"|\'[^\']*\'|[^\'">])*>';

    $result = preg_replace_callback('~(?:' . $skip . '|' . $tag . ')(*SKIP)(*FAIL)|[^\s<>]{17,}~isu', function ($match) {
        // An entity is one letter, and "&nbsp;" ends a word for this count.
        $text = str_replace("\xC2\xA0", ' ', html_entity_decode($match[0], ENT_QUOTES, 'UTF-8'));

        if (!preg_match('~\S{17,}~u', $text)) {
            return $match[0];
        }

        return '<span style="display:inline-block;min-width:4em;white-space:normal;word-break:break-word;overflow-wrap:anywhere">' . $match[0] . '</span>';
    }, $html);

    // Text that is not valid UTF-8 cannot be read by letters.
    return $result === null ? $html : $result;
}

/**
 * A box under an order line for one of its gift cards or product forms: a
 * caption and what it holds.
 *
 * @param string $legend_html  the caption ("Gift Card (1 of 2)"), escaped
 * @param string $content_html the facts or the form's table
 * @return string
 */
function pg_order_view_line_part($legend_html, $content_html)
{
    return '<div class="card order-line-part mt-4">
                                <div class="card-header bg-reset border-0 pb-0 small text-uppercase fw-bold fg-secondary">' . $legend_html . '</div>
                                <div class="card-body">' . $content_html . '</div>
                            </div>';
}

/**
 * One line of the order (Design examples, "Line row"): the picture, the
 * product's name over a grey line (SKU, the payment plan, the custom
 * product fields), "quantity × price", the shipped quantity over the
 * ordered one when the line ships, the total; the gift cards and forms
 * bought with it as boxes under the row. Its columns are the heading row's
 * (pg_order_view_line_list()).
 *
 * @param array $line name_html (escaped or a link), image_html ('' for the
 *                    box icon), meta (escaped parts of the grey line, an
 *                    empty one left out), amount_html, shipped_html
 *                    (pg_order_view_line_shipped(), '' for none),
 *                    total_html, parts_html (pg_order_view_line_part())
 * @return string
 */
function pg_order_view_line(array $line)
{
    $text = function ($key) use ($line) {
        return isset($line[$key]) && is_scalar($line[$key]) ? trim((string) $line[$key]) : '';
    };

    $image_html = $text('image_html');
    if ($image_html === '') {
        $image_html = '<span class="pg-line-image pg-line-image-none"><i class="bi bi-box-seam" aria-hidden="true"></i></span>';
    }

    $meta = isset($line['meta']) && is_array($line['meta'])
        ? implode(' · ', array_filter(array_map('trim', array_map('strval', $line['meta'])), 'strlen'))
        : '';
    $parts_html = $text('parts_html');

    return '<div class="pg-line-row">'
        . '<div class="pg-line-media pg-print-none">' . $image_html . '</div>'
        . '<div class="pg-line-name"><span class="pg-line-title">' . $text('name_html') . '</span>'
            . (($meta !== '') ? '<span class="pg-line-meta">' . $meta . '</span>' : '') . '</div>'
        . '<div class="pg-line-amount pg-tabular"><span class="visually-hidden">' . h(lang('Qty × Price')) . ': </span>' . $text('amount_html') . '</div>'
        . $text('shipped_html')
        . '<div class="pg-line-total pg-tabular"><span class="visually-hidden">' . h(lang('Total')) . ': </span>' . $text('total_html') . '</div>'
        . (($parts_html !== '') ? '<div class="pg-line-parts">' . $parts_html . '</div>' : '')
        . '</div>';
}

/**
 * The shipped quantity cell of a line row: the stepper (or the number of a
 * cancelled order) over "/ ordered". '' when there is no field (an
 * incomplete order, a line that does not keep a shipped quantity).
 *
 * @param string $field_html the stepper or the number, ready to print
 * @param mixed  $quantity   the ordered quantity
 * @return string
 */
function pg_order_view_line_shipped($field_html, $quantity)
{
    $field_html = trim((string) $field_html);

    if ($field_html === '') {
        return '';
    }

    return '<div class="pg-line-shipped">' . $field_html . '<span class="pg-line-of">/ ' . (int) $quantity . '</span></div>';
}

/**
 * A card's lines under one heading row naming their columns. The heading is
 * hidden from a screen reader: each cell names itself.
 *
 * @param string $rows_html pg_order_view_line() rows, joined
 * @param bool   $ships     the lines carry a shipped quantity column
 * @return string '' when there is no line
 */
function pg_order_view_line_list($rows_html, $ships)
{
    $rows_html = trim((string) $rows_html);

    if ($rows_html === '') {
        return '';
    }

    return '<div class="pg-line-list' . ($ships ? ' pg-line-list-ship' : '') . '">'
        . '<div class="pg-line-head" aria-hidden="true"><span></span><span>' . h(lang('Product')) . '</span><span>' . h(lang('Qty × Price')) . '</span>'
        . ($ships ? '<span>' . h(lang('Shipped')) . '</span>' : '')
        . '<span>' . h(lang('Total')) . '</span></div>'
        . $rows_html
        . '</div>';
}

/**
 * A shipment card's title: "Shipment", or "Shipment 1 / 2" when the order
 * goes to two or more addresses. Plain text.
 *
 * @param int $number the address's place, from 1
 * @param int $count  the order's addresses with lines
 * @return string
 */
function pg_order_view_shipment_title($number, $count)
{
    if ((int) $count < 2) {
        return lang('Shipment');
    }

    return lang(array('string' => 'Shipment {var:1} / {var:2}', 'vars' => array((int) $number, (int) $count)));
}

/**
 * The title of the card of lines with no address: "Items not shipped" after
 * the shipments, "Products" when the order has no address. Plain text.
 *
 * @param bool $has_address
 * @return string
 */
function pg_order_view_unshipped_title($has_address)
{
    return $has_address ? lang('Items not shipped') : lang('Products');
}

/**
 * The stored address type as the panel names it. The address forms post
 * residential or business; a value from an import is shown as it was stored.
 * Escaped.
 *
 * @param mixed $stored ship_tos.address_type
 * @return string '' for none
 */
function pg_order_view_address_type($stored)
{
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    switch (strtolower($stored)) {
        case '':
            return '';
        case 'residential':
            return h(lang('Residential'));
        case 'business':
            return h(lang('Business'));
    }

    return h(ucwords($stored));
}

/**
 * A stored country as the panel names it: a two-letter code through
 * pg_geo_country_name(), anything else (an older order that kept the name)
 * as it is. Not escaped: the name goes through h() where it is printed.
 *
 * @param mixed $stored orders.billing_country or ship_tos.country
 * @return string '' for none
 */
function pg_order_view_country($stored)
{
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    if (!preg_match('/^[A-Za-z]{2}$/', $stored)) {
        return $stored;
    }

    return pg_geo_country_name($stored);
}

/**
 * The district of an order address as it is printed before the city, or ''
 * when it only repeats the city: marketplace imports store the district in
 * both ship_tos.city and ship_tos.district. Compared the Turkish way
 * (pg_list_search_fold(): I, İ, ı and i are one letter), ignoring case and
 * spaces. Not escaped: the text goes through h() where it is printed.
 *
 * @param mixed $district ship_tos.district (null when the column is missing)
 * @param mixed $city ship_tos.city
 * @return string
 */
function pg_order_view_district($district, $city)
{
    $district = is_scalar($district) ? trim((string) $district) : '';

    if ($district === '') {
        return '';
    }

    return pg_order_view_same_place($district, $city) ? '' : $district;
}

/**
 * Whether two parts of an address name the same place: compared the Turkish
 * way (pg_list_search_fold(): İ, I and ı are one letter) with the spaces
 * left out, so "AYDIN" and "Aydın" or "IZMIR" and "İzmir" are one place. An
 * empty part names no place. Pure.
 *
 * @param mixed $a
 * @param mixed $b
 * @return bool
 */
function pg_order_view_same_place($a, $b)
{
    $fold = function ($text) {
        return (string) preg_replace('/\s+/u', '', pg_list_search_fold(is_scalar($text) ? (string) $text : ''));
    };

    $a = $fold($a);

    return ($a !== '') && ($a === $fold($b));
}

/**
 * The distinct arrival date codes the order's recipients chose, for one
 * name lookup (pg_order_view_arrival_names()).
 *
 * @param array $ship_tos rows with arrival_date_code
 * @return array
 */
function pg_order_view_arrival_codes(array $ship_tos)
{
    $codes = array();

    foreach ($ship_tos as $ship_to) {
        $code = (is_array($ship_to) && isset($ship_to['arrival_date_code']) && is_scalar($ship_to['arrival_date_code']))
            ? trim((string) $ship_to['arrival_date_code'])
            : '';

        if (($code !== '') && !in_array($code, $codes, true)) {
            $codes[] = $code;
        }
    }

    return $codes;
}

/**
 * The names of the arrival dates with these codes, code => name, from one
 * query: the name is what the checkout showed the customer. A code that two
 * rows carry takes the enabled one, else the newest. A code whose row was
 * deleted is left out, so the screen falls back to the code.
 *
 * @param array $codes pg_order_view_arrival_codes()
 * @return array
 */
function pg_order_view_arrival_names(array $codes)
{
    $names = array();

    if (count($codes) === 0) {
        return $names;
    }

    $result = db_q(
        "SELECT code, name
         FROM arrival_dates
         WHERE code IN (" . implode(', ', array_fill(0, count($codes), '?')) . ")
         ORDER BY (status = 'enabled') DESC, id DESC",
        array_values($codes)
    );

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (!isset($names[$row['code']])) {
                $names[$row['code']] = (string) $row['name'];
            }
        }
    }

    return $names;
}

/**
 * The requested arrival date as the order screen prints it: the date the
 * customer asked for, then the arrival date's name in brackets; the name
 * alone when the choice carries no date (a ship-at-once choice); the stored
 * code when its arrival date row is gone. Escaped.
 *
 * @param string $date_text the date as the screen prints it, '' for none
 * @param mixed  $code      ship_tos.arrival_date_code
 * @param array  $names     code => name, pg_order_view_arrival_names()
 * @return string
 */
function pg_order_view_arrival_text($date_text, $code, array $names)
{
    $date_text = trim((string) $date_text);
    $code = is_scalar($code) ? trim((string) $code) : '';
    $name = (($code !== '') && isset($names[$code])) ? trim((string) $names[$code]) : '';

    if ($name === '') {
        $name = $code;
    }

    if ($name === '') {
        return h($date_text);
    }

    if ($date_text === '') {
        return h($name);
    }

    return h($date_text) . ' (' . h($name) . ')';
}

/**
 * The text of the contact link on the order screen: the contact's name
 * (pg_contact_heading_name()), else the id marked as one, so a contact card
 * with none does not read as a bare number. Escaped.
 *
 * @param mixed $contact_id
 * @param mixed $first_name
 * @param mixed $last_name
 * @param mixed $company
 * @param mixed $email_address
 * @param mixed $country       contacts.business_country, for the name's order
 * @return string
 */
function pg_order_view_contact_text($contact_id, $first_name, $last_name, $company, $email_address, $country = '')
{
    $text = pg_contact_heading_name(array('first_name' => $first_name, 'last_name' => $last_name, 'company' => $company, 'email_address' => $email_address, 'business_country' => $country));

    if ($text === '') {
        $text = '#' . (int) $contact_id;
    }

    return h($text);
}

/**
 * Who an order without a contact was sold to, on the order screen: the
 * person and the firm a counter sale's bill names (an ERP account picked at
 * the till need not have a contact), else "Walk-in customer"; any other
 * order says that its contact is missing. Plain text.
 *
 * @param bool   $counter    a counter sale without a contact
 * @param string $first_name the billing name
 * @param string $last_name
 * @param string $company
 * @param string $country    the billing country, for the order of the names
 * @return string
 */
function pg_order_view_no_contact_text($counter, $first_name, $last_name, $company, $country = '')
{
    if (!$counter) {
        return lang('No contact');
    }

    $name = implode(' · ', array_filter(array(
        pg_person_name(trim((string) $first_name), trim((string) $last_name), (string) $country),
        trim((string) $company),
    ), 'strlen'));

    return ($name !== '') ? $name : lang('Walk-in customer');
}

/**
 * The printed order's shipping card (print_order.php): a recipient's rows
 * under the "Shipping Information" heading, in the print view's section
 * look. A row without a value is left out; a card with no value at all
 * prints nothing.
 *
 * @param array $rows label (plain text) => value markup (escaped text or
 *                    markup the caller built), in print order
 * @return string
 */
function pg_print_order_shipping_card(array $rows)
{
    $rows_html = '';

    foreach ($rows as $label => $value_html) {
        $rows_html .= pg_order_view_row(h((string) $label), $value_html);
    }

    if ($rows_html === '') {
        return '';
    }

    return '<div class="print-order-shipping-card" style="margin-bottom:.5em;font-size:.9em">
                <div class="ord-section-title">' . h(lang('Shipping Information')) . '</div>
                ' . $rows_html . '
            </div>';
}

/**
 * Adds one shipping form answer to the rows of pg_print_order_shipping_card():
 * headed with the question, and with the field's name behind it where another
 * row has that heading already.
 *
 * @param array       $rows
 * @param string|null $label      the field's label
 * @param string      $name       the field's stored name
 * @param string      $value_html
 * @return array
 */
function pg_print_order_answer_row(array $rows, $label, $name, $value_html)
{
    $question = pg_form_answer_question($label, $name);

    if (isset($rows[$question])) {
        $question .= ' (' . $name . ')';
    }

    $rows[$question] = $value_html;

    return $rows;
}

/**
 * The day a parcel arrived, as the panel writes a date; '' for a parcel that
 * is not marked delivered or whose day is not known.
 *
 * @param array $row a row of pg_shipment_rows()
 * @return string plain text
 */
function pg_shipment_delivered_day(array $row)
{
    $at = (($row['status'] ?? '') === 'delivered') ? (int) ($row['delivered_at'] ?? 0) : 0;

    return ($at > 0) ? (string) get_absolute_time(array('timestamp' => $at, 'type' => 'date', 'format' => 'plain_text')) : '';
}

/**
 * A recipient's tracking numbers as the printed order lists them: every
 * number, one a line, its carrier in brackets when known. Paper takes no
 * link, so unlike the order screen a number is printed whether or not its
 * carrier has a tracking page. A parcel that arrived says on which day: the
 * paper is what a shop shows a bank or a carrier. Escaped.
 *
 * @param array $parcels rows of pg_shipment_view(): number, carrier_name, and
 *                       delivered_on, the day it arrived as text, '' or left
 *                       out for one that has not (pg_shipment_delivered_day())
 * @return string
 */
function pg_print_order_tracking_text(array $parcels)
{
    $lines = array();

    foreach ($parcels as $parcel) {
        $number = isset($parcel['number']) ? trim((string) $parcel['number']) : '';

        if ($number === '') {
            continue;
        }

        $carrier = isset($parcel['carrier_name']) ? trim((string) $parcel['carrier_name']) : '';
        $arrived = isset($parcel['delivered_on']) ? trim((string) $parcel['delivered_on']) : '';
        $lines[] = h($number) . (($carrier !== '') ? ' (' . h($carrier) . ')' : '')
            . (($arrived !== '') ? ', ' . h(lang(array('string' => 'delivered on {var:1}', 'vars' => array($arrived)))) : '');
    }

    return implode('<br />', $lines);
}

/**
 * Whether the signed-in account owns the order, for the customer's order
 * history endpoints and the view order screen. A visitor who is not signed in
 * finds no account row (null), and a guest order belongs to account 0: a
 * loose comparison takes "0" and null as equal, which handed every guest order
 * to every visitor. Account 0 owns nothing.
 *
 * @param mixed $order_user_id the order's user_id column
 * @param mixed $user_id       the signed-in account's id, null when none
 * @return bool
 */
function pg_order_view_owner_matches($order_user_id, $user_id)
{
    if (!is_scalar($order_user_id) || !is_scalar($user_id)) {
        return false;
    }

    $user_id = (int) $user_id;

    return ($user_id > 0) && ((int) $order_user_id === $user_id);
}

/**
 * The liveform that carries the order history's Reorder and Retrieve notice
 * to the retrieve order next page: the form that page prints its notices
 * from. A classic shopping cart or express order page is known by its type;
 * a page drawn in the visual designer keeps its own type and prints the
 * notices of the cart or express order widget it places (the first of the
 * two in tree order). '' when the page prints neither form. Pure.
 *
 * @param mixed $page_type    page.page_type, null when the page was not found
 * @param mixed $widget_kinds the page's system widget kinds, in tree order
 * @return string 'shopping_cart', 'express_order' or ''
 */
function pg_order_history_notice_form($page_type, $widget_kinds)
{
    if ($page_type === 'shopping cart') {
        return 'shopping_cart';
    }

    if ($page_type === 'express order') {
        return 'express_order';
    }

    if (!is_array($widget_kinds)) {
        return '';
    }

    foreach ($widget_kinds as $kind) {
        if (($kind === 'shopping_cart') || ($kind === 'express_order')) {
            return $kind;
        }
    }

    return '';
}

/**
 * pg_order_history_notice_form() for a page id: reads the page's type and
 * the system widgets placed on it.
 *
 * @param mixed $page_id
 * @return string 'shopping_cart', 'express_order' or ''
 */
function pg_order_history_next_page_form($page_id)
{
    $page_id = is_scalar($page_id) ? (int) $page_id : 0;

    if ($page_id <= 0) {
        return '';
    }

    $result = db_q("SELECT page_type FROM page WHERE page_id = ?", array((string) $page_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $page_type = is_array($row) ? (string) $row['page_type'] : null;

    $kinds = array();

    if (($page_type !== null) && function_exists('pg_sw_page_widgets')) {
        foreach (pg_sw_page_widgets($page_id) as $widget) {
            $kinds[] = pg_sw_widget_kind($widget['cfg']);
        }
    }

    return pg_order_history_notice_form($page_type, $kinds);
}

/**
 * The event places a restore of a cancelled order asks for, each date named
 * by its event and time, for pg_order_view_restore_places_text().
 *
 * @param int $order_id
 * @return array rows of label (plain text), asked and free
 */
function pg_order_view_restore_places($order_id)
{
    $places = pg_order_event_places_restore_preview($order_id);

    foreach ($places as $index => $place) {
        $event = pg_calendar_event_reserved($place['event_id'], $place['date']);
        $places[$index]['label'] = is_array($event) ? trim($event['name'] . ' ' . html_entity_decode((string) $event['date_and_time_range'], ENT_QUOTES, 'UTF-8')) : '';
    }

    return $places;
}

/**
 * What the restore's question says of the event places: how many are taken
 * again, as it says of the stock, and for a date with too few free how many
 * are asked and free, by the date when the order has several. The notice
 * after a restore says only the dates that had too few. Pure.
 *
 * @param array $places   pg_order_view_restore_places(), read before the
 *                        restore: after it the order's own places are taken
 * @param bool  $restored for the notice after the restore
 * @return string plain text, '' when there is nothing to say
 */
function pg_order_view_restore_places_text(array $places, $restored = false)
{
    $asked = array_sum(array_column($places, 'asked'));
    $short = array_filter($places, function ($place) {
        return $place['asked'] > $place['free'];
    });

    if ($asked <= 0) {
        return '';
    }

    if ($short && (count($places) === 1)) {
        $vars = array($places[0]['asked'], $places[0]['free']);

        return $restored
            ? lang(array('string' => 'Event places: {var:1} asked, {var:2} free at the restore.', 'vars' => $vars))
            : lang(array('string' => 'Event places: {var:1} asked, {var:2} free now.', 'vars' => $vars));
    }

    $texts = array();

    if (!$restored) {
        $texts[] = ($asked === 1)
            ? lang('1 event place is taken again, if it is still free.')
            : lang(array('string' => '{var:1} event places are taken again, as far as they are free.', 'vars' => array($asked)));
    }

    foreach ($short as $place) {
        $vars = array($place['label'], $place['asked'], $place['free']);
        $texts[] = $restored
            ? lang(array('string' => '{var:1}: {var:2} asked, {var:3} free at the restore.', 'vars' => $vars))
            : lang(array('string' => '{var:1}: {var:2} asked, {var:3} free now.', 'vars' => $vars));
    }

    return implode(' ', $texts);
}

/**
 * The Restore Order button of the order screen's save bar: only for a
 * cancelled order, whether or not the order has a shipping address. An order
 * refunded in full gets it disabled, saying why (pg_order_refunded_in_full()).
 *
 * @param string $status        orders.status
 * @param bool|string $refunded its money went back in full, or why it is refused
 *                              (pg_order_restore_refused())
 * @param array  $sentences     what the question says after its first sentence
 *                              (pg_order_restore_sentences())
 * @return string
 */
function pg_order_view_restore_button($status, $refunded = false, array $sentences = array())
{
    if ((string) $status !== 'cancelled') {
        return '';
    }

    // Money that went back in full is not taken again by a restore
    // (pg_order_refunded_in_full()): the button stays, disabled, with why.
    if ($refunded) {
        $why = is_string($refunded) ? $refunded : pg_order_restore_refunded_message();

        return '<button type="button" class="btn my-1 btn-solid theme-warning" disabled title="' . h($why) . '"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Restore Order') . '</span><span class="visually-hidden"> ' . h($why) . '</span></button>';
    }

    $confirm = implode(' ', array_merge(array(lang('Are you sure you want to restore this order to complete?')), array_column($sentences, 'text')));

    return '<button type="submit" name="submit_restore_order" value="restore" class="btn my-1 btn-solid theme-warning" data-confirm-content="' . h($confirm) . '"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Restore Order') . '</span></button>';
}

/**
 * The heading cell of the shipped quantity column on the customer's view
 * order screen, the word in the visitor's language.
 *
 * @return string
 */
function pg_order_view_shipped_heading_cell()
{
    return '<th style="text-align: left">(' . h(lang('Shipped')) . ')</th>';
}

/**
 * A ship or delivery date typed on the order screen, as the column stores it.
 * Day, month and a four-digit year split by '.', '/', '-' or ',' (the dotted
 * form is how a date is written in Turkey), in the site's order of day and
 * month, or an ISO date. A two-digit year, a day that does not exist or any
 * other text is refused rather than saved as year 0026 or 0000-00-00.
 *
 * @param mixed $text        the posted field
 * @param bool  $month_first DATE_FORMAT is 'month_day'
 * @return array ok => bool, date => 'Y-m-d', or '' for an empty field
 */
function pg_order_ship_date_parse($text, $month_first)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    if ($text === '') {
        return array('ok' => true, 'date' => '');
    }

    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $parts) === 1) {
        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
    } elseif (preg_match('/^(\d{1,2})[.\/,-](\d{1,2})[.\/,-](\d{4})$/', $text, $parts) === 1) {
        $year = (int) $parts[3];
        $month = (int) ($month_first ? $parts[1] : $parts[2]);
        $day = (int) ($month_first ? $parts[2] : $parts[1]);
    } else {
        return array('ok' => false, 'date' => '');
    }

    if (($year < 1000) || !checkdate($month, $day, $year)) {
        return array('ok' => false, 'date' => '');
    }

    return array('ok' => true, 'date' => sprintf('%04d-%02d-%02d', $year, $month, $day));
}

/**
 * Whether a delivery date does not come before the ship date. Either one
 * empty (or the column's 0000-00-00) has nothing to compare.
 *
 * @param string $ship_date     Y-m-d
 * @param string $delivery_date Y-m-d
 * @return bool
 */
function pg_order_ship_dates_in_order($ship_date, $delivery_date)
{
    $ship_date = (string) $ship_date;
    $delivery_date = (string) $delivery_date;

    if (in_array($ship_date, array('', '0000-00-00'), true) || in_array($delivery_date, array('', '0000-00-00'), true)) {
        return true;
    }

    return strcmp($delivery_date, $ship_date) >= 0;
}

/**
 * A line's shipped quantity as update_order() writes it. An empty value
 * hides the quantity (show 0); otherwise a whole number from 0 to the
 * ordered quantity. A negative, decimal or larger value is refused: the
 * unsigned column would turn -2 into 0 and 1.5 into 2 without a word.
 *
 * @param mixed $value   the posted value
 * @param mixed $ordered order_items.quantity
 * @return array ok => bool, show => 0|1, quantity => int
 */
function pg_order_shipped_quantity($value, $ordered)
{
    $value = is_scalar($value) ? trim((string) $value) : '';

    if ($value === '') {
        return array('ok' => true, 'show' => 0, 'quantity' => 0);
    }

    if ((preg_match('/^\d{1,9}$/', $value) !== 1) || ((int) $value > max(0, (int) $ordered))) {
        return array('ok' => false, 'show' => 0, 'quantity' => 0);
    }

    return array('ok' => true, 'show' => 1, 'quantity' => (int) $value);
}

/**
 * The first reason update_order() refuses a shipping save, or '' when the
 * save may go ahead. Every recipient and line is checked before anything is
 * written: a refusal found halfway through used to leave the dates and the
 * tracking numbers of the save stored, and the next save no longer saw those
 * numbers as new, so the shipment was never announced.
 *
 * @param array $recipients the request's recipients (id, ship_date,
 *                          delivery_date, items with id and shipped_quantity)
 * @param mixed $order_id   the order the save is for
 * @param array $ship_tos   ship_tos rows by id (order_id)
 * @param array $items      order_items rows by id (recipient_id, quantity)
 * @return string
 */
function pg_order_update_request_error(array $recipients, $order_id, array $ship_tos, array $items)
{
    foreach ($recipients as $recipient_request) {

        $recipient_request = is_array($recipient_request) ? $recipient_request : array();
        $recipient_id = (isset($recipient_request['id']) && is_scalar($recipient_request['id'])) ? (string) $recipient_request['id'] : '';

        if (($recipient_id === '') || !isset($ship_tos[$recipient_id])) {
            return 'The recipient could not be found.';
        }

        if ((string) $ship_tos[$recipient_id]['order_id'] !== (string) $order_id) {
            return 'The recipient does not belong to that order.';
        }

        // Each date is a real day or empty: anything else would be stored
        // as 0000-00-00 and wipe the saved date.
        if (isset($recipient_request['ship_date']) || isset($recipient_request['delivery_date'])) {

            foreach (array('ship_date', 'delivery_date') as $date_key) {
                $date_value = isset($recipient_request[$date_key]) ? $recipient_request[$date_key] : '';

                if (!is_scalar($date_value)
                    || (!in_array((string) $date_value, array('', '0000-00-00'), true) && (pg_shipment_date((string) $date_value) !== (string) $date_value))
                ) {
                    return lang('The ship or delivery date is not a valid date.');
                }
            }
        }

        if (!isset($recipient_request['items']) || !is_array($recipient_request['items'])) {
            continue;
        }

        foreach ($recipient_request['items'] as $item_request) {

            $item_request = is_array($item_request) ? $item_request : array();
            $item_id = (isset($item_request['id']) && is_scalar($item_request['id'])) ? (string) $item_request['id'] : '';

            if (($item_id === '') || !isset($items[$item_id])) {
                return 'The item could not be found (id: ' . $item_id . ').';
            }

            if ((string) $items[$item_id]['recipient_id'] !== $recipient_id) {
                return 'The item (id: ' . $item_id . ') does not belong to that recipient (id: ' . $recipient_id . ').';
            }

            if (!isset($item_request['shipped_quantity'])) {
                continue;
            }

            if (!pg_order_shipped_quantity($item_request['shipped_quantity'], $items[$item_id]['quantity'])['ok']) {
                return lang(array('string' => 'The shipped quantity must be a whole number from 0 to {var:1}.', 'vars' => array((int) $items[$item_id]['quantity'])));
            }
        }
    }

    return '';
}

/**
 * The totals rows of the customer's printed invoice (order_invoice_print.php),
 * in print order: every figure that makes up orders.total, the total last.
 * A gift card lowers the total and a bank's instalment difference raises it,
 * neither with an order line of its own; without their rows the printed
 * figures did not add up to the total under them. A zero figure has no row,
 * the subtotal and the total always have one.
 *
 * @param array $order orders row (minor units); a missing column counts as 0
 * @param array $gift_cards the gift card discount by name
 *                          (pg_credit_order_totals_lines()): a row for each
 * @return array list of ['key', 'amount' (minor units, not negative),
 *                       'negative' (taken off), 'grand' (the total)], a named
 *                       gift card row with its 'label'
 */
function pg_order_print_totals(array $order, array $gift_cards = array())
{
    $figures = array(
        'subtotal' => false,
        'discount' => true,
        'tax' => false,
        'shipping' => false,
        'surcharge' => false,
        'gift_card_discount' => true,
        'installment_charges' => false,
    );

    $rows = array();

    foreach ($figures as $column => $negative) {
        $amount = (int) ($order[$column] ?? 0);

        if (($amount <= 0) && ($column !== 'subtotal')) {
            continue;
        }

        if (($column === 'gift_card_discount') && $gift_cards) {
            foreach ($gift_cards as $line) {
                $rows[] = array('key' => 'gift_card', 'label' => $line['label'], 'amount' => (int) $line['amount'], 'negative' => true, 'grand' => false);
            }

            continue;
        }

        $rows[] = array(
            'key' => ($column === 'gift_card_discount') ? 'gift_card' : $column,
            'amount' => $amount,
            'negative' => $negative,
            'grand' => false,
        );
    }

    $rows[] = array('key' => 'total', 'amount' => (int) ($order['total'] ?? 0), 'negative' => false, 'grand' => true);

    return $rows;
}

/**
 * The lines of the customer's printed invoice (order_invoice_print.php),
 * split the way the checkout split them: lines charged with the order, whose
 * totals make up orders.subtotal, and recurring lines whose payments start
 * after the order date, which the stored subtotal leaves out. Listed in one
 * table, the line totals came to more than the subtotal printed under them.
 * Pure.
 *
 * @param array $items          order_items rows: price, quantity (minor units),
 *                              recurring, recurring_start_date, start (the
 *                              product's start days)
 * @param int   $order_date     orders.order_date (unix time)
 * @param bool  $clearcommerce  the ClearCommerce gateway charges every
 *                              recurring line itself
 * @return array charged (rows), later (rows with 'starts', Y-m-d), subtotal
 *               (minor units of the charged rows); every row gets 'line_total'
 */
function pg_order_print_lines(array $items, $order_date, $clearcommerce = false)
{
    $order_day = date('Y-m-d', (int) $order_date);
    $split = array('charged' => array(), 'later' => array(), 'subtotal' => 0);

    foreach ($items as $item) {
        $item['line_total'] = (int) ($item['price'] ?? 0) * (int) ($item['quantity'] ?? 0);
        $recurring = !empty($item['recurring']);
        $start_date = (string) ($item['recurring_start_date'] ?? '');
        $start_days = (int) ($item['start'] ?? 0);

        if (pg_order_line_charged_today($recurring, $start_date, $start_days, $order_day, $clearcommerce)) {
            $split['charged'][] = $item;
            $split['subtotal'] += $item['line_total'];
            continue;
        }

        if (($start_date === '') || ($start_date === '0000-00-00')) {
            $start_date = date('Y-m-d', strtotime($order_day . ' +' . max(0, $start_days) . ' days'));
        }

        $item['starts'] = $start_date;
        $split['later'][] = $item;
    }

    return $split;
}

/**
 * How far one address of an order has gone, by its parcels and shipped
 * quantities: 'returned' when the carrier is bringing back, or brought back,
 * every parcel of it; 'partial' when a quantity is left to ship and a parcel
 * left the shop or some shipped quantity is above zero, 'none' when nothing
 * did; with nothing left to ship 'delivered' when every parcel is delivered,
 * 'shipped' when a parcel left or every line's shipped quantity is full. So a
 * shipped quantity below the line's own says more than a parcel does.
 *
 * The ship and delivery date are not read: checkout writes its estimates
 * into the columns staff type real days into, so a date alone proves nothing.
 *
 * What of a line was sent, and refunded before that, is pg_units_to_send()'s
 * answer: a line with no quantity typed went with its address's parcel;
 * without one it has still to leave, however old the order is, so the
 * reader's "not known" is not asked. pg_order_list_quick_sql() is the same rule in SQL.
 *
 * @param array $address lines (quantity, shipped_quantity,
 *                       show_shipped_quantity; refunded and returned units
 *                       when there are: pg_order_addresses_refunded()), parcels
 *                       (pg_shipment_pill_word() of each)
 * @return string
 */
function pg_order_view_address_shipping(array $address)
{
    $parcels = isset($address['parcels']) && is_array($address['parcels']) ? array_values($address['parcels']) : array();
    $all_delivered = ($parcels !== array());
    $all_returned = $all_delivered;
    // A bought label nothing has moved on is no parcel yet.
    $gone = (array_diff($parcels, array('label')) !== array());
    foreach ($parcels as $parcel) {
        if ((string) $parcel !== 'delivered') {
            $all_delivered = false;
        }
        if ((string) $parcel !== 'returned') {
            $all_returned = false;
        }
    }

    if ($all_returned) {
        return 'returned';
    }

    list($begun, $left_to_ship) = pg_order_view_address_units($address, $gone);

    if (!$gone && !$begun) {
        return 'none';
    }

    if ($left_to_ship) {
        return 'partial';
    }

    return $all_delivered ? 'delivered' : 'shipped';
}

/**
 * Whether some unit of an address was sent and whether some is left to send
 * (pg_units_to_send()). Pure.
 *
 * @param array $address as pg_order_view_address_shipping() takes it
 * @param bool  $gone    it has a parcel that left the shop
 * @return array array(bool sent, bool left)
 */
function pg_order_view_address_units(array $address, $gone)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $lines = isset($address['lines']) && is_array($address['lines']) ? $address['lines'] : array();
    $sent = false;
    $left = false;
    $rows = array();
    foreach (array_values($lines) as $index => $line) {
        $rows[] = array('id' => $index, 'tracked' => (bool) $gone) + $line;
    }

    foreach (pg_units_to_send(array(), $rows, 0, 0) as $units) {
        $sent = $sent || ($units['sent'] > 0);
        $left = $left || ($units['sent'] + $units['refunded'] < $units['ordered']);
    }

    return array($sent, $left);
}

/**
 * The order pill: the word for orders.status and its tone (Incomplete grey,
 * Complete and Exported teal, Cancelled rose). View Order's head and the
 * orders list's Status cell both draw it.
 *
 * @param string $status orders.status
 * @return array array(translated text, tone)
 */
function pg_order_status_pill($status)
{
    $status = (string) $status;
    $pills = array(
        'incomplete' => array(lang('Incomplete'), 'gray'),
        'complete' => array(lang('Complete'), 'teal'),
        'exported' => array(lang('Exported'), 'teal'),
        'cancelled' => array(lang('Cancelled'), 'rose'),
        // The old single-L spelling some rows still carry.
        'canceled' => array(lang('Cancelled'), 'rose'),
    );

    return isset($pills[$status]) ? $pills[$status] : array(lang(ucwords($status)), 'gray');
}

/**
 * The three pills of the order screen's head, worked out from what the
 * screen already read: the order (its status), the payment and the
 * shipping, and the shipping pill of each address for its shipment card.
 * A pill is array(translated text, tone) or null when it is not shown.
 *
 * @param array  $order     the orders row: status, total and refunded_amount
 *                          in minor units, payment_method, paid_at,
 *                          transaction_id, order_date, erp_on_account,
 *                          gift_card_short (absent: none), what else
 *                          pg_order_refund_state() reads (absent: none),
 *                          part_payment pg_order_part_payment() (absent: none),
 *                          counter_received pg_counter_sale_cancel_received()
 *                          of a cancelled counter sale (absent: not one, or
 *                          its payment is not recorded)
 * @param array  $addresses ship_to_id => see pg_order_view_address_shipping()
 * @param string $today     Y-m-d; no pill reads it, a date proves nothing
 * @return array order, payment, shipping, addresses (ship_to_id => pill),
 *               states: the words of pg_order_view_address_shipping() behind
 *               the last two, shipping (null without a pill) and addresses
 */
function pg_order_view_states(array $order, array $addresses, $today)
{
    $status = (string) ($order['status'] ?? '');
    $order_pill = pg_order_status_pill($status);

    // Payment: the awaiting state first, as the Order Information card's
    // badge words it; then the refund; then how it was paid.
    $payment = null;
    $total = (int) ($order['total'] ?? 0);
    $refund = pg_order_refund_state($order);
    $part = (isset($order['part_payment']) && is_array($order['part_payment'])) ? $order['part_payment'] : null;
    // The part the gift cards left unpaid comes first, with its amount, also
    // on an order the cards were to pay in full (total 0).
    if (pg_order_gift_card_short_waits($order)) {
        $payment = array(pg_order_gift_card_short_label($order), 'amber');
    } elseif (($part !== null) && ($part['state'] !== 'marked') && empty($order['erp_on_account'])) {
        // A part of the transfer came. A cancelled order says none of it here:
        // the Payment card names what was received. One whose return gave
        // money back owes nothing more, and is still not paid in full.
        $payment = pg_order_view_part_paid_pill($part['received'], $part['received'] + max(1, $part['left']), $status === 'cancelled');
        $payment = is_array($payment) ? array(lang($payment[0]), $payment[1]) : null;
    } elseif (($status !== 'incomplete') && (($total > 0) || (pg_order_refund_cards_gave($order) > 0))) {
        // Total 0 with cards that gave: they paid the whole order.
        if (isset($order['paid_at']) && pg_order_awaiting_payment($order)) {
            if (!empty($order['erp_on_account'])) {
                $payment = array(lang('On account'), 'amber');
            } elseif (pg_order_payment_pending($order)) {
                $payment = array(pg_order_payment_pending_label($order), 'amber');
            } elseif (pg_order_card_uncharged($order)) {
                $payment = array(pg_order_card_uncharged_label(), 'amber');
            } else {
                $payment = array(pg_order_offline_unpaid_label($order), 'amber');
            }
        } elseif ($refund === 'refunded') {
            $payment = array(lang('Refunded'), 'teal');
        } elseif ($refund === 'partly') {
            $payment = array(lang('Partially refunded'), 'amber');
        } elseif ($total <= 0) {
            $payment = array(lang('Paid'), 'teal');
        } elseif (!empty($order['erp_on_account'])) {
            $payment = array(lang('Put on account'), 'blue');
        } elseif (isset($order['paid_at']) && pg_transfer_payment_unknown($order)) {
            // From before payments were recorded: nobody knows.
            $payment = null;
        } elseif (isset($order['counter_received'], $order['paid_at']) && ($status === 'cancelled') && ((int) $order['paid_at'] === 0) && ((int) $order['counter_received'] < $total)) {
            // A counter sale names no payment method: its receipts say what
            // came. Of a part nothing is said here, as of a transfer's.
            $payment = ((int) $order['counter_received'] > 0) ? null : array(lang('No payment received'), 'gray');
        } elseif (isset($order['paid_at']) && !isset($order['counter_received']) && pg_transfer_payment_never_came($order)) {
            $payment = array(lang('No payment received'), 'gray');
        } else {
            $payment = array(lang('Paid'), 'teal');
        }
    }

    $words = array(
        'delivered' => array(lang('Delivered'), 'teal'),
        'shipped' => array(lang('Shipped'), 'blue'),
        'returned' => array(lang('Returned to sender'), 'amber'),
        'partial' => array(lang('Partially shipped'), 'amber'),
        'none' => array(lang('Not shipped'), 'gray'),
    );

    $address_pills = array();
    $address_states = array();
    $count = array('delivered' => 0, 'shipped' => 0, 'returned' => 0, 'partial' => 0, 'none' => 0);
    $settled = 0;
    $owed = false;
    foreach ($addresses as $ship_to_id => $address) {
        $address = is_array($address) ? $address : array();
        $state = pg_order_view_address_shipping($address);
        $address_pills[$ship_to_id] = $words[$state];
        $address_states[$ship_to_id] = $state;

        // Nothing went to it and nothing is left to send: every unit was
        // refunded first. The other addresses speak for the order.
        if (($state === 'none') && !empty($address['lines']) && !pg_order_view_address_units($address, false)[1]) {
            $settled++;
            continue;
        }

        $count[$state]++;
        // A parcel that came back is the address's word; the units still to
        // send keep the order from reading as shipped.
        $owed = $owed || (($state === 'returned') && pg_order_view_address_units($address, true)[1]);
    }

    $shipping = null;
    $all = count($address_pills) - $settled;
    if (($all === 0) && ($settled > 0)) {
        $all = $settled;
        $count['none'] = $settled;
    }
    if ($all > 0) {
        if ($count['delivered'] === $all) {
            $shipping = 'delivered';
        } elseif ($count['returned'] === $all) {
            $shipping = 'returned';
        } elseif (!$owed && ($count['delivered'] + $count['shipped'] + $count['returned'] === $all)) {
            $shipping = 'shipped';
        } elseif ($count['none'] < $all) {
            $shipping = 'partial';
        } else {
            $shipping = 'none';
        }

        // A cancelled order names its shipping only when some of it left.
        if (($status === 'cancelled') && ($count['none'] === $all)) {
            $shipping = null;
        }
    }

    return array(
        'order' => $order_pill,
        'payment' => $payment,
        'shipping' => ($shipping === null) ? null : $words[$shipping],
        'addresses' => $address_pills,
        'states' => array('shipping' => $shipping, 'addresses' => $address_states),
    );
}

/**
 * The head's title: "Order #1171", or "Incomplete #428" for an order that
 * has no number yet (its id). Plain text, not escaped.
 *
 * @param mixed $order_number orders.order_number
 * @param mixed $order_id     orders.id
 * @return string
 */
function pg_order_view_head_title($order_number, $order_id)
{
    $order_number = trim((string) $order_number);

    if ($order_number !== '') {
        return lang(array('string' => 'Order #{var:1}', 'vars' => array($order_number)));
    }

    return lang(array('string' => 'Incomplete #{var:1}', 'vars' => array((int) $order_id)));
}

/**
 * "2 items, 3 units": the order's lines and the sum of their quantities.
 * Plain text; '' when the order has no line.
 *
 * @param int $items
 * @param int $units
 * @return string
 */
function pg_order_view_counts_text($items, $units)
{
    $items = (int) $items;
    $units = (int) $units;

    if ($items <= 0) {
        return '';
    }

    return lang(array('string' => ($items === 1) ? '{var:1} item' : '{var:1} items', 'vars' => array($items)))
        . ', ' . lang(array('string' => ($units === 1) ? '{var:1} unit' : '{var:1} units', 'vars' => array($units)));
}

/**
 * The parts of an order address the address block and the equal-address
 * check read, trimmed: name, company, the two street lines, city, state,
 * postcode, country (a ship_tos row, or pg_order_view_billing_address()).
 *
 * @param array $address
 * @return array
 */
function pg_order_view_address_parts(array $address)
{
    $parts = array();

    foreach (array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $key) {
        $parts[$key] = is_scalar($address[$key] ?? null) ? trim((string) $address[$key]) : '';
    }

    return $parts;
}

/**
 * An order address as the lines of a postal address, plain text, in the order
 * of its country (pg_address_rows()); the country is named as
 * pg_order_view_country() names it.
 *
 * @param array $address see pg_order_view_address_parts(), and district
 * @return array rows of text and parts, empty when nothing is stored
 */
function pg_order_view_address_rows(array $address)
{
    $a = pg_order_view_address_parts($address);

    return pg_address_rows(array(
        'district' => $address['district'] ?? '',
        'salutation' => $address['salutation'] ?? '',
        'country_label' => pg_order_view_country($a['country']),
    ) + $a, 'panel');
}

/**
 * pg_order_view_address_rows() as plain texts, for the copy button.
 *
 * @param array $address
 * @return array list of strings, empty when nothing is stored
 */
function pg_order_view_address_lines(array $address)
{
    return array_column(pg_order_view_address_rows($address), 'text');
}

/**
 * The address block (Design examples, "Address block"): the address's lines
 * escaped, the name set apart, or the company of an address without one.
 *
 * @param array  $address see pg_order_view_address_parts()
 * @param string $id      the block's id, for a copy button's selection
 * @return string '' when nothing is stored
 */
function pg_order_view_address_block(array $address, $id = '')
{
    $rows = pg_order_view_address_rows($address);

    if ($rows === array()) {
        return '';
    }

    $a = pg_order_view_address_parts($address);
    // The person, or the company of an address that names nobody.
    $set_apart = (($a['first_name'] . $a['last_name']) !== '') ? 'N' : 'O';
    $html = array();

    foreach ($rows as $row) {
        $line = $row['text'];
        $name = $row['parts'][$set_apart] ?? '';

        if ($name === '') {
            $html[] = pg_rtl_isolate(h($line));
        } elseif ($name === $line) {
            $html[] = '<span class="pg-address-name">' . pg_rtl_isolate(h($name)) . '</span>';
        } else {
            $html[] = '<span class="pg-address-name">' . pg_rtl_isolate(h($name)) . '</span> · ' . pg_rtl_isolate(h($row['parts']['O']));
        }
    }

    return '<address class="pg-address"' . (((string) $id !== '') ? ' id="' . h((string) $id) . '"' : '') . '>' . implode('<br>', $html) . '</address>';
}

/**
 * The order's billing address in the keys of a ship_tos row.
 *
 * @param array $order the orders row
 * @return array
 */
function pg_order_view_billing_address(array $order)
{
    $address = array();

    foreach (array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $key) {
        $address[$key] = is_scalar($order['billing_' . $key] ?? null) ? (string) $order['billing_' . $key] : '';
    }

    return $address;
}

/**
 * Whether the billing address reads "Same as the shipping address": the
 * order has exactly one address and every part of it is equal to the
 * billing one after trimming, whatever the letters' case (folded the
 * Turkish way, pg_list_search_fold(): I, İ, ı and i are one letter). An
 * empty address is no address.
 *
 * @param array $billing  pg_order_view_billing_address()
 * @param array $ship_tos the order's lines' ship_tos rows (ship_to_id 0 for
 *                        a line that ships nowhere)
 * @return bool
 */
function pg_order_view_same_address(array $billing, array $ship_tos)
{
    $addresses = array();
    foreach ($ship_tos as $ship_to) {
        if ((int) ($ship_to['ship_to_id'] ?? 0) > 0) {
            $addresses[(int) $ship_to['ship_to_id']] = $ship_to;
        }
    }

    if (count($addresses) !== 1) {
        return false;
    }

    $fold = function (array $address) {
        return array_map('pg_list_search_fold', pg_order_view_address_parts($address));
    };

    $billing = $fold($billing);

    return (implode('', $billing) !== '') && ($billing === $fold(reset($addresses)));
}

/**
 * "First order" or "N orders": the count of the contact's orders. Plain
 * text; '' when none is counted.
 *
 * @param mixed $count pg_order_view_contact_orders_count()
 * @return string
 */
function pg_order_view_orders_count_text($count)
{
    $count = (int) $count;

    if ($count < 1) {
        return '';
    }

    if ($count === 1) {
        return lang('First order');
    }

    return lang(array('string' => '{var:1} orders', 'vars' => array($count)));
}

/**
 * The contact's orders that are not incomplete, this one counted: one query.
 * One that follows another is no order more.
 *
 * @param mixed $contact_id orders.contact_id
 * @return int 0 for no contact
 */
function pg_order_view_contact_orders_count($contact_id)
{
    $contact_id = (int) $contact_id;

    if ($contact_id < 1) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    return (int) db_value("SELECT COUNT(*) FROM orders WHERE contact_id = '" . $contact_id . "' AND status <> 'incomplete'" . pg_order_own_sale_sql() . pg_contact_since_sql('orders', $contact_id));
}

/**
 * The account that holds a counter sale's rights, for a contact with more
 * than one account: one query.
 *
 * @param mixed $contact_id orders.contact_id
 * @param int   $user_id    pg_order_rights_user_id()
 * @return array|null user_id, user_username, user_role and accounts (how many
 *                    the contact has); null for one account or none
 */
function pg_order_view_sale_account($contact_id, $user_id)
{
    $contact_id = (int) $contact_id;

    if (($contact_id < 1) || ((int) $user_id < 1)) {
        return null;
    }

    $row = db_item("SELECT user_id, user_username, user_role,
            (SELECT COUNT(*) FROM user AS contact_account WHERE contact_account.user_contact = '" . $contact_id . "') AS accounts
        FROM user WHERE user_id = '" . (int) $user_id . "' LIMIT 1");

    return (is_array($row) && ((int) $row['accounts'] > 1)) ? $row : null;
}

/**
 * The Customer card's value for that account: its name, a link for a viewer
 * who may open it, and how many accounts the contact has. Pure but for lang().
 *
 * @param array|null $account  pg_order_view_sale_account()
 * @param bool       $may_open pg_can_open_user()
 * @return string HTML, '' without an account to name
 */
function pg_order_view_sale_account_html($account, $may_open)
{
    if (!is_array($account)) {
        return '';
    }

    $name = h((string) $account['user_username']);

    return ($may_open ? '<a class="pg-link-secondary" href="edit_user.php?id=' . (int) $account['user_id'] . '">' . $name . '</a>' : $name)
        . '<span class="pg-kv-note">' . h(lang(array('string' => 'This contact has {var:1} accounts. The sale belongs to this one.', 'vars' => array((int) $account['accounts'])))) . '</span>';
}

/**
 * One row of a `.pg-kv` list of the order screen: the label and its value
 * as a grouped pair, nothing when the value is empty.
 *
 * @param string $label      the label, plain text (escaped here)
 * @param string $value_html the value: escaped text, or markup the caller built
 * @return string
 */
function pg_order_view_kv($label, $value_html)
{
    $value_html = (string) $value_html;

    if (trim($value_html) === '') {
        return '';
    }

    return '<div><dt>' . h((string) $label) . '</dt><dd>' . $value_html . '</dd></div>';
}

/**
 * How the order screen and the printed order name an order's offers. An offer
 * whose only name is the code the buyer typed is not named a second time: the
 * typed code has a row of its own, which then says that it applied.
 *
 * @param array  $offers     rows of pg_sw_list_order_applied_offers()
 * @param string $typed_code orders.special_offer_code
 * @return array 'names' the offers' names, plain text; 'typed' the typed code
 *               names an applied offer
 */
function pg_order_view_offer_names(array $offers, $typed_code)
{
    $typed_code = pg_list_search_fold(trim((string) $typed_code));
    $names = array();
    $typed = false;

    foreach ($offers as $offer) {
        $name = pg_offer_public_label($offer);

        if ($name === '') {
            continue;
        }

        if (($typed_code !== '') && (pg_list_search_fold($name) === $typed_code)) {
            $typed = true;
            continue;
        }

        $names[] = $name;
    }

    return array('names' => $names, 'typed' => $typed);
}

/**
 * The Order Information card's row of the applied offers, a line each.
 *
 * @param array $names plain text (pg_order_view_offer_names())
 * @return string '' without an offer
 */
function pg_order_view_offers_row(array $names)
{
    $lines = '';

    foreach ($names as $name) {
        $lines .= '<span class="d-block' . (($lines !== '') ? ' mt-2' : '') . '"><bdi>' . h($name) . '</bdi></span>';
    }

    return pg_order_view_kv((count($names) > 1) ? lang('Applied Offers') : lang('Applied Offer'), $lines);
}

/**
 * A recurring line's amounts added to its payment period's sums on My
 * Account's order page. A recurring product may be saved without a payment
 * period, and an older order may hold a name no longer offered: such a
 * period gets its row here instead of a sum over nothing. Pure.
 *
 * @param array     $periods period => array(name, exists, subtotal, tax)
 * @param string    $period  order_items.recurring_payment_period
 * @param int|float $amount
 * @param int|float $tax
 * @return array the periods
 */
function pg_order_view_period_add(array $periods, $period, $amount, $tax)
{
    $period = (string) $period;
    $row = ($periods[$period] ?? array()) + array('name' => $period, 'subtotal' => 0, 'tax' => 0);
    $row['exists'] = true;
    $row['subtotal'] += $amount;
    $row['tax'] += $tax;
    $periods[$period] = $row;

    return $periods;
}

/**
 * Whether a line of a placed order was sold as a recurring one, as an SQL
 * expression: the checkout writes the payment period on such a line. The
 * product says what is sold today: asked instead, a line sold at the till or
 * before its product became a subscription, paid in full with the order, was
 * listed under the recurring charges. Pure.
 *
 * @param string $line the order_items table or its alias
 * @return string 1 or 0
 */
function pg_order_line_recurring_sql($line)
{
    return "(" . $line . ".recurring_payment_period != '')";
}

/**
 * Whether a line's payment schedule (frequency, number of payments, start
 * date) is printed on the order preview, the receipts and My Account's order
 * page: the one the buyer set, and one the product fixes that ends after a
 * number of payments, or "Monthly" alone reads as a charge without an end.
 * Pure.
 *
 * @param mixed $recurring products.recurring
 * @param mixed $editable  products.recurring_schedule_editable_by_customer
 * @param mixed $payments  order_items.recurring_number_of_payments, 0 for no limit
 * @return bool
 */
function pg_order_view_schedule_told($recurring, $editable, $payments)
{
    return ((int) $recurring === 1) && (((int) $editable === 1) || ((int) $payments > 0));
}

/**
 * The payment period the cart and Express Order print beside a recurring
 * item: with the number of payments when the product fixes one. A schedule
 * the customer sets has its own boxes there. As text.
 *
 * @param string $period   Monthly, Weekly, ...
 * @param mixed  $editable products.recurring_schedule_editable_by_customer
 * @param mixed  $payments products.number_of_payments, 0 for no limit
 * @return string
 */
function pg_order_view_period_told($period, $editable, $payments)
{
    $told = lang((string) $period);

    if (((int) $editable === 1) || ((int) $payments <= 0)) {
        return $told;
    }

    return $told . ' (' . lang('Number of Payments') . ': ' . pg_format_number((int) $payments, 0) . ')';
}

/**
 * Whether an order's page (My Account, the receipt) prints the tax of a payment
 * period's recurring charges: while the store charges tax, and on an order
 * that was charged tax before the store switched Tax off, or its total would
 * read lower than the payments taken. Pure.
 *
 * @param mixed     $tax_on     ECOMMERCE_TAX
 * @param int|float $period_tax the period's tax, in units
 * @return bool
 */
function pg_order_view_period_tax_shown($tax_on, $period_tax)
{
    return ($tax_on == true) || ($period_tax > 0);
}

/**
 * Whether an order's page (the receipt, its plain text, My Account's order
 * view) prints the recipients and their shipping cost: while the store ships,
 * and on a placed order that was charged shipping before the store switched
 * Shipping off, or the rows would not add up to the total. A cart follows the
 * setting. Pure.
 *
 * @param mixed $shipping_on ECOMMERCE_SHIPPING
 * @param array $order       the orders row: status, shipping (minor units)
 * @return bool
 */
function pg_order_view_shipping_shown($shipping_on, array $order)
{
    if ($shipping_on == true) {
        return true;
    }

    return ((string) ($order['status'] ?? 'incomplete') !== 'incomplete') && ((int) ($order['shipping'] ?? 0) > 0);
}

/**
 * What cancelling this order does, one line per effect that applies, in the
 * order process_order_cancellation() takes the steps. The order screen's
 * cancel box prints them; each line is a lang() argument, so the caller
 * translates and the test reads the keys.
 *
 * Pure over the facts the caller read. A later effect is one more key in
 * $facts and one more block here; a caller may replace or drop a line by its
 * 'key'.
 *
 * The values put into a line ('driver_label', the amounts, 'invoice') are
 * HTML, escaped by the caller; the lines are printed as lang() returns them.
 *
 * @param array $facts
 *   'payment'      pg_order_cancel_payment_plan() as the box asks it, or null
 *   'transfer'     the order was paid by bank transfer (Offline Payment)
 *   'counter'      the money was taken at the counter (pg_order_refund_way())
 *   'driver_label' the payment service a void goes through
 *   'refunded_text', 'remaining_text' those two amounts of the plan, printed
 *   'card_lines'   what is said of the gift card and store credit part
 *                  (pg_order_cancel_parts_lines()), lang() arguments
 *   'credit_offer' what the cancelled order still owes, printed, when its
 *                  refund dialog can give it as store credit; '' otherwise
 *   'labels'       bought labels whose parcel has not left, each text (the
 *                  number) and href (its address's labels on the screen)
 *   'pickup'       what is said of a parcel closed for pickup
 *                  (pg_order_cancel_pickup_line()), null when none is
 *   'mails'        the customer is e-mailed (the setting, the order's kind,
 *                  an address and the site's sender)
 *   'gift_cards'   gift cards the order issued that are still usable
 *   'gift_cards_spent' the used ones of its cards, a lang() argument each
 *                  (pg_order_refund_cards_spent_texts())
 *   'commissions'  affiliate commissions and recurring commission profiles
 *                  the cancel voids
 *   'event_places' event places the order holds that are given back
 *   'event_covers' where they go (pg_order_event_places_cover_preview()):
 *                  orders sold without a place first, the rest on sale
 *   'invoice'      the number of the order's ERP invoice the box may name,
 *                  '' when none
 *   'invoice_shared' that invoice also stands for other orders
 *                  (erp_order_shared_invoice()): its document card offers a
 *                  return invoice alone
 * @return array list of ['key' => string, 'tone' => 'secondary'|'warning'|'info',
 *               'icon' => string, 'text' => lang() argument], and on the
 *               labels' line 'links' => the 'labels' given
 */
function pg_order_cancel_effects(array $facts)
{
    $effects = array();
    $add = function ($key, $tone, $icon, $text) use (&$effects) {
        $effects[] = array('key' => $key, 'tone' => $tone, 'icon' => $icon, 'text' => $text);
    };

    $plan = (isset($facts['payment']) && is_array($facts['payment'])) ? $facts['payment'] : null;
    $transfer = !empty($facts['transfer']);
    $counter = !empty($facts['counter']);

    if ($plan !== null) {
        $action = (string) ($plan['action'] ?? '');
        $refunded = (int) ($plan['refunded'] ?? 0);
        $remaining = (int) ($plan['remaining'] ?? 0);

        if (!empty($plan['card_uncharged'])) {
            $add('payment', 'info', 'bi-credit-card', array('string' => 'The card is not recorded as charged, so the cancellation refunds nothing. If you charged it, use Payment Received first.'));
        } elseif ($action === 'void') {
            $add('payment', 'secondary', 'bi-credit-card', array('string' => 'This will void the payment via {var:1}.', 'vars' => array((string) ($facts['driver_label'] ?? ''))));
        } elseif (($action === 'manual') && ($refunded > 0)) {
            $add('payment', 'warning', 'bi-exclamation-triangle', array(
                'string' => $counter ? '{var:1} of the payment was refunded already. The remaining {var:2} will NOT be refunded automatically. Give it back to the customer.' : ($transfer
                    ? '{var:1} of the payment was refunded already. The remaining {var:2} will NOT be refunded automatically. Send it back to the customer by bank transfer.'
                    : '{var:1} of the payment was refunded already. The remaining {var:2} will NOT be refunded automatically. Process the refund in your payment provider dashboard.'),
                'vars' => array((string) ($facts['refunded_text'] ?? ''), (string) ($facts['remaining_text'] ?? '')),
            ));
        } elseif (($action === 'manual') && !empty($plan['part'])) {
            $add('payment', 'warning', 'bi-exclamation-triangle', array(
                'string' => '{var:1} came in for this order and is owed back in full. It will NOT be refunded automatically. Send it back to the customer.',
                'vars' => array((string) ($facts['remaining_text'] ?? '')),
            ));
        } elseif ($action === 'manual') {
            $add('payment', 'warning', 'bi-exclamation-triangle', array('string' => $counter ? 'The payment will NOT be refunded automatically. Give the amount back to the customer.' : ($transfer
                ? 'The payment will NOT be refunded automatically. Send the amount back to the customer by bank transfer.'
                : 'The payment will NOT be refunded automatically. Process the refund in your payment provider dashboard.')));
        } elseif (($remaining <= 0) && ($refunded > 0)) {
            $add('payment', 'secondary', 'bi-credit-card', array('string' => 'The payment was already refunded in full. Cancelling the order does not touch it.'));
        }
    }

    foreach ((array) ($facts['card_lines'] ?? array()) as $card_line) {
        $add('card_part', 'warning', 'bi-wallet2', $card_line);
    }

    $credit_offer = (string) ($facts['credit_offer'] ?? '');
    if ($credit_offer !== '') {
        $add('credit_offer', 'info', 'bi-person-check', array('string' => 'Afterwards "Mark refund as processed" can give everything the order still owes, {var:1}, as store credit instead.', 'vars' => array($credit_offer)));
    }

    $labels = array_values((array) ($facts['labels'] ?? array()));
    if ($labels) {
        $add('label', 'warning', 'bi-upc-scan', array('string' => (count($labels) === 1)
            ? 'A shipping label was bought for this order. Cancel it with the carrier.'
            : 'Shipping labels were bought for this order. Cancel them with the carrier.'));
        $effects[count($effects) - 1]['links'] = $labels;
    }

    if (isset($facts['pickup'])) {
        $add('pickup', 'warning', 'bi-box-seam', $facts['pickup']);
    }

    $add('mail', 'secondary', 'bi-envelope', array('string' => !empty($facts['mails']) ? 'The customer gets an e-mail.' : 'No e-mail is sent.'));

    $gift_cards = (int) ($facts['gift_cards'] ?? 0);
    if ($gift_cards > 0) {
        $add('gift_cards', 'secondary', 'bi-gift', array('string' => 'The {var:1} gift card{suffix:1} this order issued stop working.', 'vars' => array($gift_cards), 'suffix' => array(($gift_cards === 1) ? '' : 's')));
    }

    foreach ((array) ($facts['gift_cards_spent'] ?? array()) as $spent) {
        $add('gift_card_spent', 'warning', 'bi-gift', $spent);
    }

    if ((int) ($facts['commissions'] ?? 0) > 0) {
        $add('commissions', 'secondary', 'bi-people', array('string' => 'The affiliate commission of this order is voided.'));
    }

    if ((int) ($facts['event_places'] ?? 0) > 0) {
        $covers = $facts['event_covers']['orders'] ?? array();

        if ($covers) {
            $add('event_covers', 'secondary', 'bi-calendar-event', array('string' => 'Event places of this order go to orders sold without one: {var:1}.', 'vars' => array(implode(', ', array_map(function ($cover) {
                return '#' . h($cover['order_number']) . ' (' . (int) $cover['places'] . ')';
            }, $covers)))));
        }

        if (!$covers || ((int) $facts['event_covers']['rest'] > 0)) {
            $add('event_places', 'secondary', 'bi-calendar-event', array('string' => $covers ? 'Its other event places are freed for others.' : 'The event places of this order are freed for others.'));
        }
    }

    $invoice = (string) ($facts['invoice'] ?? '');
    if ($invoice !== '') {
        $add('invoice', 'info', 'bi-receipt', array(
            'string' => !empty($facts['invoice_shared'])
                ? 'This order has invoice {var:1}, which also stands for other orders. Cancelling the order does not change it: afterwards the order\'s document card offers to issue a return invoice, which takes this order\'s lines back, and then to record the money going back.'
                : 'This order has invoice {var:1}. Cancelling the order does not change it: afterwards the order\'s document card offers to cancel the invoice (if it has not been made official) or to issue a return invoice, and then to record the money going back.',
            'vars' => array($invoice),
        ));
    }

    return $effects;
}

/**
 * The cancel box's stock switches, by the units the cancel may put back
 * (pg_order_cancel_stock_offer()): the units that have not left the shop, on,
 * as a cancel with no box does, and those that left, off, for goods that came
 * back. One with no units is not drawn. A counter sale's line says the goods
 * come back at the counter. Pure.
 *
 * @param array $offer here, sent (units)
 * @param bool  $local a counter sale (orders.type = 'local')
 * @return array list of 'name' (the posted field), 'label' (lang() argument),
 *               'on' bool, 'units' int, 'lines' (lang() arguments)
 */
function pg_order_cancel_stock_switches(array $offer, $local)
{
    $here = max(0, (int) $offer['here']);
    $sent = max(0, (int) $offer['sent']);
    $switches = array();

    if ($here > 0) {
        if ($sent > 0) {
            $line = ($here === 1)
                ? array('string' => '1 unit has not left and goes back to the stock.')
                : array('string' => '{var:1} units have not left and go back to the stock.', 'vars' => array($here));
        } else {
            $line = ($here === 1)
                ? array('string' => '1 unit goes back to the stock.')
                : array('string' => '{var:1} units go back to the stock.', 'vars' => array($here));
        }

        $switches[] = array(
            'name'  => 'put_stock_back',
            'label' => array('string' => 'Put the stock back'),
            'on'    => true,
            'units' => $here,
            'lines' => $local ? array($line, array('string' => 'The goods are expected back at the counter.')) : array($line),
        );
    }

    if ($sent > 0) {
        $switches[] = array(
            'name'  => 'put_sent_stock_back',
            'label' => array('string' => 'Put the sent units back'),
            'on'    => false,
            'units' => $sent,
            'lines' => array(($sent === 1)
                ? array('string' => '1 unit was sent. Turn this on only when the goods came back.')
                : array('string' => '{var:1} units were sent. Turn this on only when the goods came back.', 'vars' => array($sent))),
        );
    }

    return $switches;
}

/**
 * What a switch of the posted cancel box says: null (the default) when the
 * box did not draw it, else the switch; an unchecked box posts nothing, hence
 * off. Pure.
 *
 * @param mixed $shown  the switch's <name>_shown field ('1' when drawn)
 * @param mixed $switch the checkbox
 * @return bool|null
 */
function pg_order_cancel_stock_asked($shown, $switch)
{
    if ((string) $shown !== '1') {
        return null;
    }

    return ((string) $switch === '1');
}

/**
 * The value of a cancelled order's "Stock put back" row, null for no row.
 * Pure.
 *
 * @param int $units the units the cancel, and a refund before it, put back
 *                   (pg_order_stock_returned_units())
 * @return array|null lang() argument
 */
function pg_order_view_stock_put_back_text($units)
{
    $units = max(0, (int) $units);

    if ($units === 0) {
        return null;
    }

    return ($units === 1)
        ? array('string' => '1 unit')
        : array('string' => '{var:1} units', 'vars' => array($units));
}

/**
 * The receipts a counter sale's invoice was paid with, for the order screen
 * and the printed order alike. A receipt cancelled in the ERP (its reversal
 * row) took nothing and is left out. Cash rounded to a coin: the row names the
 * cash, the difference is told apart and counts as paid. A sale whose invoice
 * was cancelled has its receipts tied to the order, less what of them pays
 * another invoice.
 *
 * @param int $invoice_id orders.erp_invoice_id, 0 for none
 * @param int $order_id
 * @return array [list of ['id', 'method', 'amount' minor units, 'till'],
 *               the rounding, minor units]
 */
function pg_order_view_counter_receipts($invoice_id, $order_id)
{
    if ((int) $invoice_id <= 0) {
        return array(pg_order_cancel_received_ready() ? (array) db_items(pg_order_view_counter_tied_sql($order_id)) : array(), 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $receipts = (array) db_items("SELECT c.id, c.payment_method AS method, s.amount, ca.name AS till
        FROM " . pg_erp_settlements_sql("e.invoice_id = '" . (int) $invoice_id . "'") . " s
        INNER JOIN erp_account_transactions t ON (t.id = s.account_txn_id) AND (t.doc_type = 'collection')
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        LEFT JOIN erp_cash_accounts ca ON ca.id = c.cash_account_id
        WHERE NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE (r.doc_type = 'cancel') AND (r.doc_id = c.id))
        ORDER BY c.id");
    $rounded = pg_cash_rounding_of(array_column($receipts, 'id'));

    foreach ($receipts as $key => $receipt) {
        $receipts[$key]['amount'] -= min(0, $rounded[(int) $receipt['id']]['amount'] ?? 0);
    }

    return array($receipts, array_sum(array_column($rounded, 'amount')));
}

/**
 * The receipts tied to a counter sale whose invoice was cancelled, in the
 * currency it was invoiced in (another one at the invoice's rate), as
 * pg_order_cancel_received_sql() adds them up. Pure.
 *
 * @param int $order_id
 * @return string SQL: id, method, amount, till
 */
function pg_order_view_counter_tied_sql($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $spent = pg_erp_settled_receipt_sql('c.id');

    return "SELECT * FROM (SELECT c.id, c.payment_method AS method, ca.name AS till,
            CASE WHEN c.currency = bill.currency THEN c.amount - " . pg_erp_settled_sql($spent) . "
                ELSE ROUND((c.amount_base - " . pg_erp_settled_sql($spent, '', 'amount_base') . ") / NULLIF(bill.exchange_rate, 0)) END AS amount
        FROM erp_cash_transactions c
        INNER JOIN erp_invoices bill ON bill.id = (SELECT MAX(last_bill.id) FROM erp_invoices last_bill
            WHERE (last_bill.order_id = '" . (int) $order_id . "') AND (last_bill.direction = 'sales') AND (last_bill.doc_type = 'invoice'))
        LEFT JOIN erp_cash_accounts ca ON ca.id = c.cash_account_id
        WHERE (c.order_id = '" . (int) $order_id . "') AND (c.direction = 'in') AND (c.doc_type = 'collection')
            AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE (r.doc_type = 'cancel') AND (r.doc_id = c.id))) tied
        WHERE tied.amount > 0
        ORDER BY tied.id";
}

/**
 * The payment lines of a printed counter sale, the paper its customer takes
 * home: paid, partly paid or unpaid, each payment by its method and what is
 * still to be paid. One paid at the till reads paid, whatever the store has
 * yet to record. The till's name is the staff's and stays off the paper.
 * Pure but for lang().
 *
 * @param array    $payment  pg_order_view_counter_payment()
 * @param array    $receipts pg_order_view_counter_receipts()[0]
 * @param int      $left     still to be paid, minor units
 * @param callable $money    minor units to the printed amount
 * @return string HTML
 */
function pg_order_print_counter_payment(array $payment, array $receipts, $left, callable $money)
{
    $owed = is_array($payment['pill']) && empty($payment['to_record']);
    $output = '<div><strong>' . h(lang($owed ? $payment['pill'][0] : $payment['title'])) . '</strong></div>';

    foreach ($receipts as $receipt) {
        $output .= '<div>' . h(lang(pg_order_view_counter_method($receipt['method']))) . ': ' . $money((int) $receipt['amount']) . '</div>';
    }

    if (((int) $left > 0) && $owed) {
        $output .= '<div>' . h(lang('Still to be paid')) . ': ' . $money((int) $left) . '</div>';
    }

    return $output;
}

/**
 * What a counter sale's Payment card says: only what the sale recorded.
 * Without the ERP nothing records how it was paid, so it says "Paid at the
 * counter"; with the ERP the receipts written against the order's invoice
 * (pg_local_order_complete()) are the payment, and with none the card says
 * so. A cancelled sale that took money says it goes back by hand, naming the
 * receipts that stay, until the refund is recorded.
 *
 * @param array $sale
 *   'erp'       the ERP was on for the sale: its payment is the receipts
 *   'receipts'  list of ['id' => cash id, 'method' => code, 'till' => name,
 *               'amount' => minor units]
 *   'rounding'  what the receipts stand for less the cash they took
 *   'total'     the order's total, minor units
 *   'returned'  what went back on return invoices, minor units
 *               (pg_order_erp_returned()): the sale asks for that much less
 *   'cancelled' the order is cancelled
 *   'paid_now'  the buyer paid in full at the till (orders.paid_at), whether
 *               its receipt was written or not
 *   'back'      what a cancelled sale still has to give back, minor units;
 *               0 leaves the note out, null or absent: not known
 *   'back_text' that amount as money text when a part went back already
 * @return array 'title' lang() argument, 'paid' minor units recorded (null
 *               when nothing records it), 'pill' null or [lang() argument,
 *               tone] for the head, 'note' null or lang() argument,
 *               'to_record' the buyer paid and the store has yet to record it
 */
function pg_order_view_counter_payment(array $sale)
{
    $erp = !empty($sale['erp']);
    $receipts = isset($sale['receipts']) && is_array($sale['receipts']) ? $sale['receipts'] : array();
    $total = (int) ($sale['total'] ?? 0);
    $cancelled = !empty($sale['cancelled']);

    $back_text = (string) ($sale['back_text'] ?? '');
    $asks_back = $cancelled && (!isset($sale['back']) || ((int) $sale['back'] > 0));
    $by_hand = ($back_text !== '')
        ? array('string' => 'Paid at the counter: {var:1} is still to be given back by hand.', 'vars' => array($back_text))
        : array('string' => 'Paid at the counter: give the money back by hand.');

    if (!$erp) {
        return array(
            'title' => array('string' => 'Paid at the counter'),
            'paid' => null,
            'pill' => null,
            'to_record' => false,
            'note' => ($asks_back && ($total > 0)) ? $by_hand : null,
        );
    }

    $paid = (int) ($sale['rounding'] ?? 0);
    $numbers = array();
    foreach ($receipts as $receipt) {
        $paid += (int) ($receipt['amount'] ?? 0);
        $numbers[] = '#' . (int) ($receipt['id'] ?? 0);
    }

    // A sale that took nothing keeps the word of its whole total: goods that
    // went back do not make it a paid one.
    $asked = $total - max(0, (int) ($sale['returned'] ?? 0));
    // The buyer owes nothing: the pill asks the store to record the money.
    $to_record = !empty($sale['paid_now']) && !$cancelled && ($paid < $asked);
    $record_pill = array(array('string' => 'Payment to record'), 'amber');

    if (($numbers === array()) && !empty($sale['paid_now'])) {
        return array(
            'title' => array('string' => 'Paid at the counter'),
            'paid' => 0,
            'pill' => $to_record ? $record_pill : null,
            'to_record' => $to_record,
            'note' => ($asks_back && ($total > 0)) ? $by_hand : null,
        );
    }

    if ($numbers === array()) {
        return array(
            'title' => array('string' => 'No payment recorded'),
            'paid' => 0,
            'pill' => (!$cancelled && ($total > 0)) ? array(array('string' => 'Unpaid'), 'amber') : null,
            'to_record' => false,
            'note' => null,
        );
    }

    return array(
        'title' => array('string' => 'Paid at the counter'),
        'paid' => $paid,
        'pill' => $to_record ? $record_pill : pg_order_view_part_paid_pill($paid, $asked, $cancelled),
        'to_record' => $to_record,
        'note' => $asks_back ? pg_order_view_counter_receipts_note($numbers, $back_text) : null,
    );
}

/**
 * The note of a cancelled counter sale whose receipts stay in the ERP. Pure.
 *
 * @param string[] $numbers   the receipts, '#41'
 * @param string   $back_text what is still to be given back when a part went
 *                            back already, '' for all of it
 * @return array lang() argument
 */
function pg_order_view_counter_receipts_note(array $numbers, $back_text)
{
    $one = (count($numbers) === 1);
    $names = implode(', ', $numbers);

    if ((string) $back_text !== '') {
        return array(
            'string' => $one
                ? 'Paid at the counter: {var:1} is still to be given back by hand. Receipt {var:2} stays in the ERP.'
                : 'Paid at the counter: {var:1} is still to be given back by hand. Receipts {var:2} stay in the ERP.',
            'vars' => array((string) $back_text, $names),
        );
    }

    return array(
        'string' => $one
            ? 'Paid at the counter: give the money back by hand. Receipt {var:1} stays in the ERP.'
            : 'Paid at the counter: give the money back by hand. Receipts {var:1} stay in the ERP.',
        'vars' => array($names),
    );
}

/**
 * What a cancelled counter sale still has to give back, as its Payment card
 * asks for it. A refund marked as processed writes no amount and is all of
 * it. Pure.
 *
 * @param string   $refund_status orders.refund_status
 * @param int      $refunded      orders.refunded_amount
 * @param array    $owed          pg_credit_refund_cancel_owed()
 * @param callable $money         minor units to money text
 * @return array 'back' minor units, 'back_text' it as money text when a part
 *               went back already, else ''
 */
function pg_order_view_counter_back($refund_status, $refunded, array $owed, callable $money)
{
    $back = ((string) $refund_status === 'refunded') ? 0 : max(0, (int) $owed['payment']);
    $part = ($back > 0) && (((int) $refunded > 0) || ((int) $owed['sent'] > 0));

    return array('back' => $back, 'back_text' => $part ? $money($back) : '');
}

/**
 * The payment pill of an order whose receipts do not reach its total, for a
 * counter sale and for a bank transfer that came in part alike.
 *
 * @param int  $paid      minor units received
 * @param int  $total     minor units the order costs
 * @param bool $cancelled a cancelled order asks for no more
 * @return array|null [lang() argument, tone], null when it is not partly paid
 */
function pg_order_view_part_paid_pill($paid, $total, $cancelled)
{
    return (!$cancelled && ((int) $paid < (int) $total)) ? array(array('string' => 'Partially paid'), 'amber') : null;
}

/**
 * The word a counter sale's receipt row gives its way of paying
 * (erp_cash_transactions.payment_method), as the till names it.
 *
 * @param string $method
 * @return string lang() argument
 */
function pg_order_view_counter_method($method)
{
    $words = array(
        'cash' => array('string' => 'Cash'),
        'card' => array('string' => 'Card'),
        'transfer' => array('string' => 'Bank transfer'),
        'cheque' => array('string' => 'Cheque'),
    );

    return $words[(string) $method] ?? array('string' => 'Other');
}
