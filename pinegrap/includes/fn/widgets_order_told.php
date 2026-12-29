<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Order View widget and the order e-mail drawn from it tell the
 * buyer beside the lines, as the classic receipt does: the account the order
 * opened, access that waits, the membership's line, what a bundle held, a
 * subscription that will not renew, the booking a deposit holds, the page
 * the buyer came for and the products' own receipt messages. As tokens and flags, and as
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');

/**
 * What an order's page or e-mail has to tell.
 *
 * @param array $order          the orders row: id, user_id, status
 * @param bool  $just_completed this session has just placed the order
 * @param bool  $is_mail        the order's own receipt e-mail is drawn
 * @return array account_email, account_url, account_mine (bool),
 *               account_link_mailed (bool), account_told, waiting,
 *               no_renewal, members (order item id => HTML), contents
 *               (pg_bundle_order_contents()), bookings, events and
 *               preorders (order item id => plain text), return_url, withdrawal_url, messages
 *               (the products' own HTML)
 */
function pg_order_view_told(array $order, $just_completed, $is_mail)
{
    $order_id = (int) $order['id'];
    $told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => array(), 'bookings' => array(), 'events' => pg_order_view_told_events($order_id), 'preorders' => array(), 'return_url' => '', 'messages' => array());

    // The account is told on the receipt alone, and only for the order that
    // opened it: the session keeps the account of its last order.
    $entry = ($just_completed || $is_mail) ? pg_order_new_account_entry() : null;

    if (is_array($entry) && !empty($entry['user_id']) && ((int) $entry['user_id'] === (int) $order['user_id'])) {
        $told['account_email'] = pg_order_new_account_email();
        $told['account_mine'] = pg_order_new_account_drawn_for_customer();
        $told['account_url'] = pg_order_new_account_link();
        $told['account_link_mailed'] = pg_order_new_account_link_mailed();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
    $told['account_told'] = ($just_completed || $is_mail) ? pg_account_opening_order_told() : '';

    // That an order is cancelled its status already says.
    if ((string) $order['status'] !== 'cancelled') {
        $access = pg_order_access_receipt_messages($order_id);
        $told['messages'] = ((string) $order['status'] === 'incomplete') ? array() : pg_order_view_told_messages($order_id, $access);
        $told['waiting'] = pg_order_view_told_waiting($access);
        $told['preorders'] = pg_order_view_told_preorders($order_id);
    }

    $notes = pg_order_receipt_notes($order_id);
    $told['no_renewal'] = pg_order_receipt_no_renewal_text($notes);
    // A card saved without a payment has no token: it stands above the order.
    $told['card_saved'] = $notes['card_saved'];
    $told['contents'] = $notes['contents'];
    $told['return_shipping'] = $notes['return_shipping'];
    // The e-mail's address proves the order; the page's asks who is there.
    $told['withdrawal_url'] = $is_mail ? $notes['withdrawal_url'] : pg_withdrawal_order_url($order_id);

    foreach (array_keys($notes['members']) as $order_item_id) {
        $told['members'][(int) $order_item_id] = pg_order_receipt_member_words($notes['members'][$order_item_id]);
    }

    if (is_array($notes['booking'])) {
        $order_item_id = (int) $notes['booking']['order_item_id'];
        $told['bookings'][$order_item_id] = pg_order_receipt_booking_words($notes, $order_item_id);
    }

    if ($just_completed && !$is_mail) {
        $told['return_url'] = pg_order_access_way_back($order_id);
    }

    return $told;
}

/**
 * What an order's products wait for, a line each: two products may wait for
 * different things, and what is not named reads as given. Pure.
 *
 * @param array $messages pg_order_access_receipt_messages(), product id => HTML
 * @return string plain text, lines parted by "\n"
 */
function pg_order_view_told_waiting(array $messages)
{
    $texts = array();

    foreach ($messages as $message) {
        $text = trim(html_entity_decode(strip_tags((string) $message), ENT_QUOTES, 'UTF-8'));

        if (($text !== '') && !in_array($text, $texts, true)) {
            $texts[] = $text;
        }
    }

    return implode("\n", $texts);
}

/**
 * What the ordered products say themselves once they are bought ("Order
 * Receipt Message"), where a download's link stands. Each message once, as
 * three sizes of one pattern may carry the same.
 *
 * @param int   $order_id
 * @param array $access   pg_order_access_receipt_messages(): the products
 *                        whose own message waits or is withdrawn
 * @return array HTML of the site's own
 */
function pg_order_view_told_messages($order_id, array $access)
{
    $messages = array();

    foreach ((array) db_items(
        "SELECT order_items.product_id, products.order_receipt_message
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (products.order_receipt_message <> '')
        ORDER BY order_items.ship_to_id, order_items.id") as $row) {
        $message = trim((string) $row['order_receipt_message']);

        if (($message !== '') && ($message !== '<p />') && !isset($access[$row['product_id']]) && !in_array($message, $messages, true)) {
            $messages[] = $message;
        }
    }

    return $messages;
}

/**
 * The calendar event dates an order reserved, in words. An order that
 * reserved none costs one query; nothing is said while the calendars are
 * off. A date no longer on the calendar says so.
 *
 * @param int $order_id
 * @return array order item id => plain text
 */
function pg_order_view_told_events($order_id)
{
    $events = array();

    if (!defined('CALENDARS') || (CALENDARS != true)) {
        return $events;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    foreach ((array) db_items(
        "SELECT id, calendar_event_id, recurrence_number
        FROM order_items
        WHERE (order_id = '" . (int) $order_id . "') AND (calendar_event_id > 0)" . pg_order_item_active_sql() . "
        ORDER BY id") as $line) {
        $words = pg_order_view_told_event_words(pg_calendar_event_order_line((int) $line['calendar_event_id'], (int) $line['recurrence_number']));

        if ($words !== '') {
            $events[(int) $line['id']] = $words;
        }
    }

    // Of an event with several kinds of ticket each line names its kind.
    if ($events) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
        $events = array_replace($events, array_intersect_key(pg_event_ticket_order_lines($order_id), $events));
    }

    return $events;
}

/**
 * What the lines that are sent later say of it (pg_preorder_order_labels()),
 * each beside its product's name.
 *
 * @param int $order_id
 * @return array order item id => plain text
 */
function pg_order_view_told_preorders($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

    $labels = pg_preorder_order_labels($order_id);
    $preorders = array();

    if (!$labels) {
        return $preorders;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.product_name, " . pg_order_line_title_sql() . " AS title
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        if (isset($labels[(int) $line['id']])) {
            $name = trim((string) $line['title']);
            $preorders[(int) $line['id']] = (($name !== '') ? $name : (string) $line['product_name']) . ': ' . $labels[(int) $line['id']];
        }
    }

    return $preorders;
}

/**
 * One reserved date: the event's name, its day and hour as its page writes
 * them, and its place, the name and the place in the page's language.
 *
 * @param array|false $event pg_calendar_event_order_line()
 * @return string plain text, '' for no event
 */
function pg_order_view_told_event_words($event)
{
    if (!is_array($event)) {
        return '';
    }

    $details = array_filter(array(
        trim(html_entity_decode(strip_tags((string) $event['date_and_time_range']), ENT_QUOTES, 'UTF-8')),
        pg_tr_data_text(trim((string) ($event['location'] ?? ''))),
    ), 'strlen');

    return pg_tr_data_text((string) $event['name']) . ($details ? ': ' . implode(', ', $details) : '');
}

/**
 * Those lines, escaped. Pure but for h().
 *
 * @param string $waiting pg_order_view_told_waiting()
 * @return string HTML
 */
function pg_order_view_told_waiting_html($waiting)
{
    return str_replace("\n", '<br>', h($waiting));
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
        'can_withdraw_online' => ($told['withdrawal_url'] ?? '') !== '',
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
        '__access_waiting_text' => pg_order_view_told_waiting_html($told['waiting']),
        '__no_renewal_text' => h($told['no_renewal']),
        '__access_return_url' => h($told['return_url']),
        '__withdrawal_online_url' => h($told['withdrawal_url'] ?? ''),
        '__withdrawal_online_label' => h(pg_withdrawal_online_label()),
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
        $lines[] = pg_order_view_told_waiting_html($told['waiting']);
    }

    if (($told['account_email'] !== '') && !$placed(array('__new_account_email', '__new_account_set_password_url', 'has_new_account', 'has_set_password_link'))) {
        $lines[] = pg_order_view_told_account_html($told);
    } elseif (!empty($told['account_link_mailed'])) {
        $lines[] = h(pg_form_account_no_link_text(true));
    } elseif (($told['account_told'] ?? '') !== '') {
        $lines[] = h($told['account_told']);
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

    if (!empty($told['events']) && !$placed(array('__item_event_name', '__item_event_date'))) {
        $lines[] = implode('<br>', array_map('h', $told['events']));
    }

    if (!empty($told['preorders']) && !$placed(array('__item_preorder_label'))) {
        $lines[] = implode('<br>', array_map('h', $told['preorders']));
    }

    if (($told['no_renewal'] !== '') && !$placed(array('__no_renewal_text', 'has_no_renewal'))) {
        $lines[] = h($told['no_renewal']);
    }

    if (($told['card_saved'] ?? '') !== '') {
        $lines[] = h($told['card_saved']);
    }

    // Who pays for sending goods back has no token either.
    if (($told['return_shipping'] ?? '') !== '') {
        $lines[] = h($told['return_shipping']);
    }

    $messages = '';

    foreach ($told['messages'] ?? array() as $message) {
        $messages .= '<div class="pg-order-message" style="margin-bottom: 15px">' . $message . '</div>';
    }

    return (($lines === array())
        ? ''
        : '<div class="alert alert-info pg-order-told" role="status" style="margin-bottom: 15px"><p style="margin: 0">' /* @pg-site-output */
            . implode('</p><p style="margin: 8px 0 0">', $lines) . '</p></div>') . $messages;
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
            : h(pg_form_account_no_link_text(!empty($told['account_link_mailed']))));
}
