<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The event, day and hour of what a cart reserves, told above a checkout
 * whose layout does not write them on its lines, and in the notices about a
 * cart's lines. An order's page and its receipt say them through
 * widgets_order_told.php.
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
 * A reserved event with its day and hour as one line of plain text:
 * "Entry 10:00, Saturday 6 February 2027 10:00 - 10:30". Pure but for the
 * site's translation of the event's name.
 *
 * @param array|false|null $event get_calendar_event()
 * @return string '' for no event
 */
function pg_reserved_event_text($event)
{
    $name = is_array($event) ? trim((string) ($event['name'] ?? '')) : '';

    if ($name === '') {
        return '';
    }

    $when = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($event['date_and_time_range'] ?? '')), ENT_QUOTES, 'UTF-8')));

    return pg_tr_data_text($name) . (($when !== '') ? ', ' . $when : '');
}

/**
 * A cart line's product with the event and date it reserved, as a notice
 * names a line: two dates of one product read the same without it. Pure but
 * for the site's translation of the event's name.
 *
 * @param string      $name  the product
 * @param array|false $event pg_calendar_event_reserved(), false for a deleted one
 * @return string plain text, $name alone for no event
 */
function pg_reserved_line_name($name, $event)
{
    $event = pg_reserved_event_text($event);

    return ($event === '') ? (string) $name : $name . ' - ' . $event;
}

/**
 * The event, day and hour each reserved line holds, as one line of text:
 * "2 × Adult: Entry 10:00, Saturday 6 February 2027 10:00 - 10:30". In the
 * page's language, an event's and a product's name through the site's
 * translation. Lines that reserve nothing are left out. Pure but for that.
 *
 * @param array $items rows of quantity, title (the product's name) and
 *                     calendar_event (get_calendar_event())
 * @return string[] plain text
 */
function pg_reserved_event_lines(array $items)
{
    $lines = array();

    foreach ($items as $item) {
        $event = pg_reserved_event_text($item['calendar_event'] ?? null);

        if ($event === '') {
            continue;
        }

        $title = trim((string) ($item['title'] ?? ''));
        $lines[] = (int) $item['quantity'] . ' × '
            . (($title !== '') ? pg_tr_data_text($title) . ': ' : '')
            . $event;
    }

    return $lines;
}

/**
 * Whether a checkout layout writes the reserved event on its
 * lines itself. Pure.
 *
 * @param string $tree_json the widget's layout as it was saved
 * @return bool
 */
function pg_reserved_events_placed($tree_json)
{
    return strpos((string) $tree_json, '__item_calendar_event') !== false;
}

/**
 * The block above a checkout whose layout names no reserved event on its
 * lines: two entries of one day read the same there, and the day and hour are
 * what the visitor has to check before paying.
 *
 * @param array  $items     the cart's lines: quantity, short_description,
 *                          product_name, calendar_event
 * @param string $tree_json
 * @return string HTML, '' for nothing to say
 */
function pg_checkout_reserved_events_html(array $items, $tree_json)
{
    if (pg_reserved_events_placed($tree_json)) {
        return '';
    }

    foreach ($items as $i => $item) {
        $short = trim((string) ($item['short_description'] ?? ''));
        $items[$i]['title'] = ($short !== '') ? $short : (string) ($item['product_name'] ?? '');
    }

    $lines = pg_reserved_event_lines($items);

    return ($lines === array())
        ? ''
        : '<div class="alert alert-info pg-order-told" style="margin-bottom: 15px"><p style="margin: 0">' /* @pg-site-output */
            . implode('<br>', array_map('h', $lines)) . '</p></div>';
}
