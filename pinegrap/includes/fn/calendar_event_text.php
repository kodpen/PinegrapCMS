<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text message to the people who reserved a calendar event and whose
 * order has no e-mail address, when the event moves, is cancelled or takes
 * place after all, and the list of those nobody could tell, for staff to
 * call. It goes where the site texts its customers about their orders,
 * through the same queue, and is about the reader's own reservation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most dates of a series one text message lists. */
const PG_CALENDAR_EVENT_TEXT_DATES = 3;

/**
 * Whether one of the messages about an order is switched on. Pure.
 *
 * @param array $settings pg_sms_message_settings()
 * @return bool
 */
function pg_calendar_event_texts_switched_on(array $settings)
{
    foreach (array('order_received', 'order_shipped', 'order_delivered') as $event) {
        if (!empty($settings[$event]['on'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the site tells its customers about their orders by text message
 * now. Without the general job a text would wait in the queue and expire
 * there, and staff would read that its reader was told.
 *
 * @return bool
 */
function pg_calendar_event_texts_on()
{
    return pg_calendar_event_texts_switched_on(pg_sms_message_settings()) && (pg_sms_site_refusal() === '') && pg_sms_job_alive();
}

/**
 * How staff reach the buyer of an order. Pure but for the country of a
 * number typed without its code.
 *
 * @param array $order order_number, billing_first_name, billing_last_name,
 *                     billing_phone_number, billing_country, type
 * @param bool  $texts pg_calendar_event_texts_on()
 * @return array order_number, name, phone (as typed), dial (with its country
 *               code, '' when it cannot be read) and number (E.164 digits,
 *               '' when no text goes to this order)
 */
function pg_calendar_event_text_contact(array $order, $texts)
{
    $phone = trim((string) $order['billing_phone_number']);
    $number = pg_sms_number($phone, (string) $order['billing_country']);

    return array(
        'order_number' => (string) $order['order_number'],
        'name'         => trim($order['billing_first_name'] . ' ' . $order['billing_last_name']),
        'phone'        => $phone,
        'dial'         => pg_sms_dial($number),
        // A till buyer is told too: this is a notice about what the sale
        // booked. Every other sender leaves a counter sale out
        // (pg_order_is_counter_sale()).
        'number'       => ($texts && pg_sms_order_texted($order)) ? $number : '',
    );
}

/**
 * Order lines with what pg_calendar_event_text_contact() says of their order.
 *
 * @param array $rows rows with order_id
 * @return array the same rows with order_number, name, phone, dial and number
 */
function pg_calendar_event_text_contacts(array $rows)
{
    $ids = array_unique(array_filter(array_map('intval', array_column($rows, 'order_id'))));
    $contacts = array();

    if ($ids) {
        $texts = pg_calendar_event_texts_on();
        $orders = (array) db_items(
            "SELECT id, order_number, billing_first_name, billing_last_name, billing_phone_number, billing_country, "
                . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . "
            FROM orders
            WHERE id IN (" . implode(',', $ids) . ")");

        foreach ($orders as $order) {
            $contacts[(int) $order['id']] = pg_calendar_event_text_contact($order, $texts);
        }
    }

    foreach ($rows as $i => $row) {
        $rows[$i] = ($contacts[(int) $row['order_id']] ?? array('order_number' => '', 'name' => '', 'phone' => '', 'dial' => '', 'number' => '')) + $row;
    }

    return $rows;
}

/**
 * What one person is told by and known by: their address, else the number a
 * text goes to. Pure.
 *
 * @param array $row email and number of an order line
 * @return string '' for somebody who cannot be told
 */
function pg_calendar_event_text_key(array $row)
{
    if ((string) $row['email'] !== '') {
        return mb_strtolower((string) $row['email'], 'UTF-8');
    }

    return ((string) ($row['number'] ?? '') !== '') ? '+' . $row['number'] : '';
}

/**
 * Those staff have to call, one entry a person: orders with the same phone
 * number are one, and an order without a number stands alone. Pure.
 *
 * @param array $rows order lines with order_id, order_number, name, phone, dial
 * @return array lists of name, phone, dial and orders (order id => order number)
 */
function pg_calendar_event_text_left(array $rows)
{
    $left = array();

    foreach ($rows as $row) {
        // A number typed with and without its country code is one person's.
        $dial = (string) ($row['dial'] ?? '');
        $dial = ($dial !== '') ? $dial : (string) preg_replace('/[^\d+]+/', '', (string) ($row['phone'] ?? ''));
        $key = ($dial !== '') ? 'p' . $dial : 'o' . (int) $row['order_id'];

        if (!isset($left[$key])) {
            $left[$key] = array('name' => '', 'phone' => (string) ($row['phone'] ?? ''), 'dial' => $dial, 'orders' => array());
        }

        if ($left[$key]['name'] === '') {
            $left[$key]['name'] = (string) ($row['name'] ?? '');
        }

        $left[$key]['orders'][(int) $row['order_id']] = (string) ($row['order_number'] ?? '');
    }

    return array_values($left);
}

/**
 * The orders of those a message was refused for, added to those nobody had
 * an address or a number of. Pure.
 *
 * @param array $rows      every affected order line
 * @param int[] $order_ids the orders not told
 * @return array pg_calendar_event_text_left()
 */
function pg_calendar_event_text_left_of(array $rows, array $order_ids)
{
    return pg_calendar_event_text_left(array_filter($rows, function ($row) use ($order_ids) {
        return in_array((int) $row['order_id'], $order_ids, true);
    }));
}

/**
 * A text of several sentences behind the store's name, no longer than the
 * longest message the order texts take. Sentences that no longer fit leave a
 * "…". Pure.
 *
 * @param string   $store
 * @param string[] $sentences
 * @return string
 */
function pg_calendar_event_text_fit($store, array $sentences)
{
    $most = pg_sms_message_max_length();
    $text = pg_sms_message_render('^^store^^:', array('store' => $store));

    foreach (array_values($sentences) as $i => $sentence) {
        $longer = $text . ' ' . $sentence;

        if (mb_strlen($longer, 'UTF-8') > $most - 2) {
            return rtrim(mb_substr(($i === 0) ? $longer : $text, 0, $most - 2, 'UTF-8')) . ' …';
        }

        $text = $longer;
    }

    return $text;
}

/**
 * The text to one person about what changed, in the language held while it
 * is called: the event, its day, and the new time or place, or that it will
 * not take place. Pure but for lang().
 *
 * @param string $store       the site's name
 * @param string $name        the event's name
 * @param array  $changes     pg_calendar_event_notice_change() by number
 * @param array  $before      pg_calendar_event_notice_side() before
 * @param array  $after       the same after
 * @param string $date_format
 * @param string $time_format
 * @return string
 */
function pg_calendar_event_text_changed($store, $name, array $changes, array $before, array $after, $date_format, $time_format)
{
    $dates = function (array $windows, array $side, $whole, $times = false) use ($date_format, $time_format) {
        return implode(', ', pg_calendar_event_notice_dates($windows, $side, $whole, $date_format, $time_format, $times, PG_CALENDAR_EVENT_TEXT_DATES));
    };
    $new_place = ($before['place'] !== $after['place'])
        ? (($after['place'] !== '') ? $after['place'] : lang('Place: not given')) : '';
    $new_name = pg_calendar_event_notice_new_name($before, $after);

    // The place ends its sentence where the new name follows it.
    if (($new_place !== '') && ($new_name !== '')) {
        $new_place = rtrim($new_place, '.') . '.';
    }

    $sentences = array();
    $gone = array();
    $gone_whole = true;

    foreach ($changes as $change) {
        if ($change['kind'] === 'gone') {
            $gone = array_merge($gone, $change['was']);
            $gone_whole = $gone_whole && $change['whole'];
            continue;
        }

        $moved = ($change['was'] !== $change['now']) || ($before['all_day'] !== $after['all_day']);
        $was = $dates($change['was'], $before, $change['whole']);
        $now = $dates($change['now'], $after, $change['whole']);

        // An event that hides its times and moved by an hour reads the same
        // on both sides without them.
        if ($moved && ($was === $now)) {
            $was = $dates($change['was'], $before, $change['whole'], true);
            $now = $dates($change['now'], $after, $change['whole'], true);
        }

        if (!$moved) {
            $template = lang('The place of ^^event^^ on ^^date^^ has changed. ^^place^^');
        } elseif ($new_place !== '') {
            $template = lang('^^event^^ on ^^date^^ has moved to ^^new_date^^. ^^place^^');
        } else {
            $template = lang('^^event^^ on ^^date^^ has moved to ^^new_date^^.');
        }

        $sentences[] = pg_sms_message_render($template, array('event' => $name, 'date' => $was, 'new_date' => $now, 'place' => $new_place));
    }

    if ($sentences && ($new_name !== '')) {
        $sentences[] = pg_sms_message_render(lang('It is now called ^^event^^.'), array('event' => $new_name));
    }

    if ($gone) {
        sort($gone);
        $sentences[] = pg_sms_message_render(lang('^^event^^ on ^^date^^ will not take place.'),
            array('event' => $name, 'date' => $dates(array_values(array_unique($gone, SORT_REGULAR)), $before, $gone_whole && (count($changes) === 1))));
    }

    return pg_calendar_event_text_fit($store, $sentences);
}

/**
 * The text to one person whose dates of several events on one day will not
 * take place, in the language held while it is called. The day and what
 * became of it come first: a long list of events ends in "…". Pure but for
 * lang().
 *
 * @param string $store
 * @param array  $parts       pg_calendar_event_notice_deliver_parts()
 * @param string $date_format
 * @param string $time_format
 * @return string
 */
function pg_calendar_event_text_day($store, array $parts, $date_format, $time_format)
{
    $events = array();

    foreach ($parts as $part) {
        $change = reset($part['changes']);
        $clock = (!$part['before']['all_day'] && $part['before']['show_start']) ? date($time_format, $change['was'][0][0]) . ' ' : '';
        $events[] = $clock . pg_calendar_event_notice_line($part['before']['name']);
    }

    return pg_calendar_event_text_fit($store, array(pg_sms_message_render(
        lang('Your reservations on ^^date^^ will not take place: ^^events^^'),
        array('date' => pg_calendar_event_notice_day_of($parts, $date_format), 'events' => implode(', ', $events)))));
}

/**
 * The text to one person about a cancelled date that takes place after all,
 * with what each of their orders holds of it now. Pure but for lang().
 *
 * @param string   $store
 * @param string   $name  the event's name
 * @param string   $date  the date in words
 * @param string[] $lines pg_calendar_event_back_lines()
 * @return string
 */
function pg_calendar_event_text_back($store, $name, $date, array $lines)
{
    array_unshift($lines, pg_sms_message_render(lang('^^event^^ on ^^date^^ takes place after all.'), array('event' => $name, 'date' => $date)));

    return pg_calendar_event_text_fit($store, $lines);
}

/**
 * Queues one person's text in the language of their order, as the order
 * texts are queued: a service message, dropped when it could not go out
 * within two days or before what it is about is over.
 *
 * @param string   $number   E.164 digits
 * @param string   $language '' for the site's own
 * @param callable $build    returns the text
 * @param int      $until    when the event is over
 * @return string texted or failed
 */
function pg_calendar_event_text_post($number, $language, callable $build, $until)
{
    $text = pg_tr_hold_language(($language !== '') ? $language : pg_tr_source_language(), $build);
    $expires = time() + 2 * 86400;
    $queued = pg_sms_enqueue(pg_sms_dial($number), $text, 'order', array('expires_at' => ((int) $until > time()) ? min((int) $until, $expires) : $expires));

    return $queued['ok'] ? 'texted' : 'failed';
}

/**
 * Whether a user may see the phone numbers of orders: who may open them. Pure.
 *
 * @param array|null $user validate_user(): role, manage_ecommerce
 * @return bool
 */
function pg_calendar_event_text_sees_phones($user)
{
    return is_array($user) && (((int) ($user['role'] ?? 3) < 3) || !empty($user['manage_ecommerce']));
}

/**
 * Those staff have to call, one a line: the name, the number to press and
 * their orders.
 *
 * @param array $left pg_calendar_event_text_left()
 * @return string HTML, '' for nobody
 */
function pg_calendar_event_text_left_html(array $left)
{
    $lines = array();

    foreach ($left as $person) {
        $parts = array();

        if ($person['name'] !== '') {
            $parts[] = h($person['name']);
        }

        $parts[] = ($person['dial'] !== '')
            ? '<a href="tel:' . h($person['dial']) . '" class="text-nowrap" dir="ltr">' . h($person['phone']) . '</a>'
            : h(lang('No phone number'));

        foreach ($person['orders'] as $order_id => $order_number) {
            $parts[] = '<a href="view_order.php?id=' . (int) $order_id . '" class="text-nowrap">'
                . h(lang(array('string' => 'Order #{var:1}', 'vars' => array($order_number)))) . '</a>';
        }

        $lines[] = '<span class="d-block text-break mt-1">' . implode(' · ', $parts) . '</span>';
    }

    return implode('', $lines);
}
