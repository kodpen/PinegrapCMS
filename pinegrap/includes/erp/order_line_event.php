<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the event date an order's line reserved, in the line's description.
 *
 * Several dates of one event in one order are one product at one price; the
 * invoice tells them apart by the event and its date behind the product's
 * name. The words are written once, when the document is made: the printed
 * page, the return and the e-document all read them from the line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * An order's lines with the event and the date each one reserved
 * (event_name, event_date; plain text), in the language the customer ordered
 * in, which is the invoice's (erp_mail_invoice_lang()). A line of no event,
 * or of one deleted since, comes back as it is. A date taken off the calendar
 * later is still named, without the order page's remark about it: the
 * document says what was sold, not how the calendar stands today.
 *
 * @param array         $order orders row (legal_acceptance)
 * @param array         $items order_items rows
 * @param callable|null $read  (event id, date number) => get_calendar_event();
 *                             null reads the calendar when the site has one
 * @return array
 */
function erp_order_items_with_events($order, $items, $read = null)
{
    $items = (array) $items;
    $reserved = array_filter($items, function ($item) {
        return (int) ($item['calendar_event_id'] ?? 0) > 0;
    });

    if (!$reserved) {
        return $items;
    }

    if ($read === null) {
        if (!defined('CALENDARS') || !CALENDARS) {
            return $items;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
        $read = 'pg_calendar_event_reserved';
    }

    return pg_order_mail_lang($order, function () use ($items, $reserved, $read) {
        $events = array();

        foreach ($reserved as $index => $item) {
            $event_id = (int) $item['calendar_event_id'];
            $number = (int) ($item['recurrence_number'] ?? 0);
            $key = $event_id . '/' . $number;

            if (!isset($events[$key])) {
                $event = call_user_func($read, $event_id, $number);
                $events[$key] = is_array($event) ? array(
                    'event_name' => trim((string) $event['name']),
                    'event_date' => trim(html_entity_decode(strip_tags((string) $event['date_and_time_range']), ENT_QUOTES, 'UTF-8')),
                    'event_place' => trim((string) ($event['location'] ?? '')),
                ) : array();
            }

            $items[$index] = $events[$key] + $item;
        }

        return $items;
    });
}

/**
 * The description of an order's line on a document: the product's name, and
 * behind it the event, the date it reserved and its place in the order page's
 * words (pg_order_view_told_event_words()), "Night - Dog hotel: Monday,
 * January 4, 2027, Room 1". At most as long as erp_invoice_items.description and a
 * line at an e-document provider, with room left for the product's code
 * Paraşüt gets behind it (erp_edoc_parasut_line_text()). A longer one leaves
 * the place out; then the product's name is cut, then the event's; never the
 * date. Pure.
 *
 * @param array $item short_description, product_name, and event_name,
 *                    event_date and event_place from erp_order_items_with_events()
 * @return string  Plain text
 */
function erp_order_line_description($item)
{
    $title = (string) ($item['short_description'] ?: $item['product_name']);
    $date = (string) ($item['event_date'] ?? '');

    if ($date === '') {
        return $title;
    }

    $cut = function ($text, $length) {
        return (mb_strlen($text) <= $length) ? $text : rtrim(mb_substr($text, 0, max(0, $length - 1))) . '…';
    };

    $code = trim((string) ($item['product_name'] ?? ''));
    $room = 255 - (($code !== '') ? mb_strlen($code) + 3 : 0) - mb_strlen(' - : ' . $date);
    $event = (string) ($item['event_name'] ?? '');
    $place = (string) ($item['event_place'] ?? '');

    if (($place !== '') && (mb_strlen($title . $event . ', ' . $place) <= $room)) {
        $date .= ', ' . $place;
        $room -= mb_strlen(', ' . $place);
    }

    // A name that has to give way keeps its first words.
    $title = $cut($title, max($room - mb_strlen($event), min(40, intdiv(max(0, $room), 2))));
    $event = $cut($event, max(0, $room - mb_strlen($title)));

    return $title . ' - ' . (($event !== '') ? $event . ': ' : '') . $date;
}
