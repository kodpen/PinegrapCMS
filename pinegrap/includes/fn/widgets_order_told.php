<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Order View widget and the order e-mail drawn from it tell the
 * buyer beside the lines, as the classic receipt does: the account the order
 * opened, access that waits, the membership's line, what a bundle held, a
 * subscription that will not renew, the booking a deposit holds, and the page
 * the buyer came for. As tokens and flags, and as
 * one block above the order for a layout that places none of them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

/**
 * What an order's page or e-mail has to tell.
 *
 * @param array $order          the orders row: id, user_id, status
 * @param bool  $just_completed this session has just placed the order
 * @param bool  $is_mail        the order's own receipt e-mail is drawn
 * @return array account_email, account_url, account_mine (bool), waiting,
 *               no_renewal, members (order item id => HTML), contents
 *               (pg_bundle_order_contents()), bookings (order item id => plain
 *               text), events (pg_reserved_event_lines()), return_url
 */
function pg_order_view_told(array $order, $just_completed, $is_mail)
{
    $order_id = (int) $order['id'];
    $told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => array(), 'bookings' => array(), 'events' => array(), 'return_url' => '');

    // The account is told on the receipt alone, and only for the order that
    // opened it: the session keeps the account of its last order.
    $entry = ($just_completed || $is_mail) ? pg_order_new_account_entry() : null;

    if (is_array($entry) && !empty($entry['user_id']) && ((int) $entry['user_id'] === (int) $order['user_id'])) {
        $told['account_email'] = pg_order_new_account_email();
        $told['account_mine'] = pg_order_new_account_drawn_for_customer();
        $told['account_url'] = pg_order_new_account_link();
    }

    // That an order is cancelled its status already says.
    if ((string) $order['status'] !== 'cancelled') {
        foreach (pg_order_access_receipt_messages($order_id) as $message) {
            if ($message !== '') {
                $told['waiting'] = trim(html_entity_decode(strip_tags($message), ENT_QUOTES, 'UTF-8'));
                break;
            }
        }
    }

    $notes = pg_order_receipt_notes($order_id);
    $told['no_renewal'] = pg_order_receipt_no_renewal_text($notes);
    // A card saved without a payment has no token: it stands above the order.
    $told['card_saved'] = $notes['card_saved'];
    $told['contents'] = $notes['contents'];

    foreach (array_keys($notes['members']) as $order_item_id) {
        $told['members'][(int) $order_item_id] = pg_order_receipt_member_words($notes['members'][$order_item_id]);
    }

    if (is_array($notes['booking'])) {
        $order_item_id = (int) $notes['booking']['order_item_id'];
        $told['bookings'][$order_item_id] = pg_order_receipt_booking_words($notes, $order_item_id);
    }

    // A place that was given up with its order is no longer to be come for.
    if ((string) $order['status'] !== 'cancelled') {
        $told['events'] = pg_order_reserved_event_lines($order_id);
    }

    if ($just_completed && !$is_mail) {
        $told['return_url'] = pg_order_access_way_back($order_id);
    }

    return $told;
}

/**
 * The widget's visibility flags. Pure.
 *
 * @param array $told pg_order_view_told()
 * @return array flag => bool
 */
function pg_order_view_told_flags(array $told)
{
    return array(
        'has_new_account' => $told['account_email'] !== '',
        'has_set_password_link' => $told['account_url'] !== '',
        'has_access_waiting' => $told['waiting'] !== '',
        'has_no_renewal' => $told['no_renewal'] !== '',
        'has_access_return' => $told['return_url'] !== '',
    );
}

/**
 * The widget's tokens, escaped. Pure but for h().
 *
 * @param array $told pg_order_view_told()
 * @return array token => HTML
 */
function pg_order_view_told_values(array $told)
{
    return array(
        '__new_account_email' => h($told['account_email']),
        '__new_account_set_password_url' => h($told['account_url']),
        '__access_waiting_text' => h($told['waiting']),
        '__no_renewal_text' => h($told['no_renewal']),
        '__access_return_url' => h($told['return_url']),
    );
}

/**
 * The block above the order: what the layout places no token or flag for.
 * Pure but for lang().
 *
 * @param array  $told      pg_order_view_told()
 * @param string $tree_json the widget's layout as it was saved
 * @return string HTML, '' for nothing left to say
 */
function pg_order_view_told_html(array $told, $tree_json)
{
    $placed = function (array $names) use ($tree_json) {
        foreach ($names as $name) {
            if (strpos((string) $tree_json, $name) !== false) {
                return true;
            }
        }

        return false;
    };

    $lines = array();

    if (($told['return_url'] !== '') && !$placed(array('__access_return_url', 'has_access_return'))) {
        $lines[] = pg_order_access_way_back_html($told['return_url']);
    }

    if (($told['waiting'] !== '') && !$placed(array('__access_waiting_text', 'has_access_waiting'))) {
        $lines[] = h($told['waiting']);
    }

    if (($told['account_email'] !== '') && !$placed(array('__new_account_email', '__new_account_set_password_url', 'has_new_account', 'has_set_password_link'))) {
        $lines[] = pg_order_view_told_account_html($told);
    }

    if (!empty($told['contents']) && !$placed(array('__item_contents'))) {
        $lines[] = implode('<br>', pg_bundle_contents_named($told['contents']));
    }

    if (($told['members'] !== array()) && !$placed(array('__item_member_line'))) {
        // Every line of an order carries the same number and place.
        $lines[] = reset($told['members']);
    }

    if (($told['bookings'] !== array()) && !$placed(array('__item_booking'))) {
        $lines[] = h(reset($told['bookings']));
    }

    if (!empty($told['events']) && !pg_reserved_events_placed($tree_json)) {
        $lines[] = implode('<br>', array_map('h', $told['events']));
    }

    if (($told['no_renewal'] !== '') && !$placed(array('__no_renewal_text', 'has_no_renewal'))) {
        $lines[] = h($told['no_renewal']);
    }

    if (($told['card_saved'] ?? '') !== '') {
        $lines[] = h($told['card_saved']);
    }

    return ($lines === array())
        ? ''
        : '<div class="alert alert-info pg-order-told" role="status" style="margin-bottom: 15px"><p style="margin: 0">' /* @pg-site-output */
            . implode('</p><p style="margin: 8px 0 0">', $lines) . '</p></div>';
}

/**
 * The new account in that block, in the words of pg_order_new_account_block().
 * Pure but for lang().
 *
 * @param array $told pg_order_view_told()
 * @return string HTML
 */
function pg_order_view_told_account_html(array $told)
{
    if (!$told['account_mine']) {
        return h(lang(array('string' => 'A new account was created with this order: {var:1}', 'vars' => array($told['account_email']))));
    }

    return h(lang('We have created a new account for you so you can view your orders on our site.'))
        . '<br>' . h(lang('Email')) . ': <span translate="no">' . h($told['account_email']) . '</span><br>'
        . (($told['account_url'] !== '')
            ? '<a href="' . h($told['account_url']) . '">' . h(lang('Set your password')) . '</a>'
            : h(lang('You can set a password with "Forgot password" on the sign-in page.')));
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
        $event = $item['calendar_event'] ?? null;

        if (!is_array($event) || (trim((string) ($event['name'] ?? '')) === '')) {
            continue;
        }

        $title = trim((string) ($item['title'] ?? ''));
        $when = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($event['date_and_time_range'] ?? '')), ENT_QUOTES, 'UTF-8')));
        $lines[] = (int) $item['quantity'] . ' × '
            . (($title !== '') ? pg_tr_data_text($title) . ': ' : '')
            . pg_tr_data_text(trim((string) $event['name']))
            . (($when !== '') ? ', ' . $when : '');
    }

    return $lines;
}

/**
 * pg_reserved_event_lines() of a placed order. A date taken off the calendar
 * is not named: the tickets page says what became of it.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_order_reserved_event_lines($order_id)
{
    if (!defined('CALENDARS') || (CALENDARS != true)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    $items = (array) db_items(
        "SELECT order_items.quantity, order_items.calendar_event_id, order_items.recurrence_number,
            COALESCE(NULLIF(products.short_description, ''), order_items.product_name, '') AS title
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.calendar_event_id > 0)" . pg_order_item_active_sql() . "
        ORDER BY order_items.id");

    foreach ($items as $i => $item) {
        $gone = pg_calendar_event_date_gone_now((int) $item['calendar_event_id'], (int) $item['recurrence_number']);
        $items[$i]['calendar_event'] = $gone ? null : get_calendar_event((int) $item['calendar_event_id'], (int) $item['recurrence_number']);
    }

    return pg_reserved_event_lines($items);
}

/**
 * Whether a cart, checkout or order layout writes the reserved event on its
 * lines itself. Pure.
 *
 * @param string $tree_json the widget's layout as it was saved
 * @return bool
 */
function pg_reserved_events_placed($tree_json)
{
    return preg_match('/__item_(calendar_event|event_name|event_date)/', (string) $tree_json) === 1;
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
