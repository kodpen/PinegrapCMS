<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the e-mail to the customer of a restored order says is missing: the
 * units the stock did not hold and the event places that were not free, by
 * name and number, the booking that stays cancelled and the subscription the
 * cancellation stopped. The shop's own figures (what it has in stock, how
 * many places are free) are for the staff alone and stand in no e-mail.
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

/**
 * What a restore could not give back, for its customer. Called in the
 * language the customer ordered in (pg_order_mail_lang()): the names are read
 * and written in it.
 *
 * @param int   $order_id
 * @param array $found        what pg_order_restore_cancelled() found
 * @param int   $cancelled_at the orders.cancelled_at the restore cleared
 * @return array items (rows of name and units), sentences (plain text); both
 *               empty when the order came back whole
 */
function pg_order_restored_missing($order_id, array $found, $cancelled_at)
{
    $items = array();

    foreach ($found['stock'] ?? array() as $product) {
        $items[] = array('name' => (string) pg_tr_data_text($product['name']), 'units' => $product['asked'] - $product['had']);
    }

    foreach ($found['places'] ?? array() as $place) {
        if ($place['asked'] > $place['free']) {
            $event = pg_calendar_event_reserved($place['event_id'], $place['date']);
            $name = is_array($event) ? trim(pg_tr_data_text($event['name']) . ' ' . html_entity_decode((string) $event['date_and_time_range'], ENT_QUOTES, 'UTF-8')) : '';
            $items[] = array('name' => ($name !== '') ? $name : lang('Event'), 'units' => $place['asked'] - $place['free']);
        }
    }

    $booking = pg_booking_deposit_of_order($order_id);
    $sentences = array();

    if (is_array($booking) && in_array($booking['state'], array('cancelled', 'lapsed'), true)) {
        $sentences[] = lang(array('string' => 'Your booking stays cancelled: {var:1}.', 'vars' => array(pg_booking_deposit_name(array('service' => (string) pg_tr_data_text($booking['service'])) + $booking))));
    }

    $names = array_map(function ($name) {
        return (string) pg_tr_data_text($name);
    }, pg_order_restored_subscriptions($order_id, $cancelled_at));

    if ($names) {
        $sentences[] = (count($names) === 1)
            ? lang(array('string' => 'Your subscription to {var:1} is not started again.', 'vars' => $names))
            : lang(array('string' => 'Your subscriptions to {var:1} are not started again.', 'vars' => array(implode(', ', $names))));
    }

    return array(
        'items'     => array_values(array_filter($items, function ($item) { return $item['units'] > 0; })),
        'sentences' => $sentences,
    );
}

/**
 * The products of the subscriptions this order started and its cancellation
 * stopped. One that ended or was cancelled before is not among them.
 *
 * @param int $order_id
 * @param int $cancelled_at the orders.cancelled_at the restore cleared
 * @return string[] names, each once
 */
function pg_order_restored_subscriptions($order_id, $cancelled_at)
{
    if (((int) $cancelled_at <= 0) || !pg_subscriptions_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
    $names = array();

    foreach ((array) db_items("SELECT " . pg_order_line_title_sql() . " AS title, products.name
        FROM subscriptions
        LEFT JOIN order_items ON order_items.id = subscriptions.order_item_id
        LEFT JOIN products ON products.id = subscriptions.product_id
        WHERE (subscriptions.order_id = '" . (int) $order_id . "') AND (subscriptions.status = 'cancelled') AND (subscriptions.cancelled_at >= '" . (int) $cancelled_at . "')
        ORDER BY subscriptions.id") as $row) {
        $title = pg_product_title_text($row['title']);
        $names[] = ($title !== '') ? $title : (string) $row['name'];
    }

    return array_values(array_unique(array_filter($names, 'strlen')));
}

/**
 * The block of the e-mail that names what is missing. Pure but for lang().
 *
 * @param array $missing pg_order_restored_missing()
 * @return string HTML, '' when nothing is
 */
function pg_order_restored_missing_html(array $missing)
{
    $html = '';

    if (!empty($missing['items'])) {
        $html .= '<p style="margin:0 0 4px;">' . h(lang('These are missing from your order at the moment:')) . '</p><ul style="margin:0 0 12px;padding-left:20px;">';

        foreach ($missing['items'] as $item) {
            $html .= '<li>' . h($item['name'] . ' × ' . pg_format_number($item['units'], 0)) . '</li>';
        }

        $html .= '</ul>';
    }

    foreach ($missing['sentences'] ?? array() as $sentence) {
        $html .= '<p style="margin:0 0 12px;">' . h($sentence) . '</p>';
    }

    return $html;
}
