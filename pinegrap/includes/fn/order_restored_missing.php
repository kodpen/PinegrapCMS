<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the e-mail to the customer of a restored order says is missing: the
 * units the stock did not hold and the event places that were not free, by
 * name and number, the booking that stays cancelled and the subscription that
 * is not started again. The shop's own figures (what it has in stock, how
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
 * @param array $found    what pg_order_restore_cancelled() found
 * @return array items (rows of name and units), sentences (plain text); both
 *               empty when the order came back whole
 */
function pg_order_restored_missing($order_id, array $found)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');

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

    $sentences[] = pg_order_subscriptions_not_restarted_text(pg_order_subscriptions_stopped_count($order_id));

    return array(
        'items'     => array_values(array_filter($items, function ($item) { return $item['units'] > 0; })),
        'sentences' => array_values(array_filter($sentences, 'strlen')),
    );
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
