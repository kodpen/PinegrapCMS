<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What staff read of a cancelled order's restore, in the question before it
 * and in the answer after it: the units the stock does not hold, the event
 * places that are not free, the booking that stays cancelled, the
 * subscription that is not started again, and what else needs a person. One
 * list (pg_order_restore_sentences()) for every screen that restores.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancelled_before.php');

/**
 * What a restore of a cancelled order would meet now. Read it before the
 * restore: after it the order's own units and places count as sold.
 *
 * @param int $order_id
 * @return array stock (pg_order_stock_restore_preview()), places
 *               (pg_order_view_restore_places()), preorder_over
 *               (pg_preorder_restore_over_text()), erp
 *               (pg_order_restore_erp_preview()), before
 *               (pg_order_cancelled_before_read())
 */
function pg_order_restore_preview($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_restore.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_erp.php');

    return array(
        'stock'         => pg_order_stock_restore_preview($order_id),
        'places'        => pg_order_view_restore_places($order_id),
        'preorder_over' => pg_preorder_restore_over_text($order_id),
        'erp'           => pg_order_restore_erp_preview($order_id),
        'before'        => pg_order_cancelled_before_read($order_id),
    );
}

/**
 * The units of the stock. The question says how many are taken again and, for
 * a product with too few, how many are asked and in stock; the answer says
 * only the products that had too few. Pure but for lang().
 *
 * @param array $products rows of label, asked, had, closed (the name of the
 *                        location that is closed to sale, '' for none)
 * @param bool  $restored for the answer after the restore
 * @return string plain text, '' when there is nothing to say
 */
function pg_order_restore_stock_text(array $products, $restored = false)
{
    $asked = array_sum(array_column($products, 'asked'));
    $short = array_filter($products, function ($product) {
        return $product['asked'] > $product['had'];
    });

    if ($asked <= 0) {
        return '';
    }

    $texts = array();

    if (!$restored && (!$short || (count($products) > 1))) {
        $texts[] = ($asked === 1)
            ? lang('1 unit is taken from the stock again, as far as it holds.')
            : lang(array('string' => '{var:1} units are taken from the stock again, as far as it holds.', 'vars' => array($asked)));
    }

    foreach ($short as $product) {
        if ((string) $product['closed'] !== '') {
            $texts[] = lang(array('string' => '{var:1}: {var:2} asked, none taken: {var:3} is closed to sale.', 'vars' => array($product['label'], $product['asked'], $product['closed'])));
            continue;
        }

        $vars = array($product['label'], $product['asked'], $product['had']);
        $texts[] = $restored
            ? lang(array('string' => '{var:1}: {var:2} asked, {var:3} in stock at the restore.', 'vars' => $vars))
            : lang(array('string' => '{var:1}: {var:2} asked, {var:3} in stock now.', 'vars' => $vars));
    }

    return implode(' ', $texts);
}

/**
 * The booking whose deposit the order is, when it was cancelled: a restore
 * does not book it again. Pure but for lang().
 *
 * @param array|null $facts pg_booking_deposit_of_order()
 * @return string plain text, '' for no booking or one that stands
 */
function pg_order_restore_booking_text($facts)
{
    if (!is_array($facts) || !in_array($facts['state'], array('cancelled', 'lapsed'), true)) {
        return '';
    }

    return lang(array('string' => 'The booking stays cancelled: {var:1}.', 'vars' => array(pg_booking_deposit_name($facts))));
}

/**
 * The sentences of a restore, in the order they are read.
 *
 * @param int        $order_id
 * @param array      $found    pg_order_restore_preview() for the question,
 *                             what pg_order_restore_cancelled() found for the
 *                             answer
 * @param bool       $restored for the answer after the restore
 * @param array|null $user     validate_user(): who may open the booking gets
 *                             its link in html
 * @return array rows of kind (stock, places, booking, subscription, access,
 *               gift_cards, preorder, erp_money, erp_invoice, key_code, withdrawal, mail), warning
 *               (something was not given back or waits for a person), text
 *               (plain), html and names (the records it names beside the order: kind of the Workspace's
 *               ws_record_kinds() or ws_change_types() => id, 0 for none in
 *               particular)
 */
function pg_order_restore_sentences($order_id, array $found, $restored = false, $user = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_restore.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_erp.php');

    $order_id = (int) $order_id;
    $booking = pg_booking_deposit_of_order($order_id);
    $texts = array(
        'stock'        => pg_order_restore_stock_text($found['stock'] ?? array(), $restored),
        'places'       => pg_order_view_restore_places_text($found['places'] ?? array(), $restored),
        'booking'      => pg_order_restore_booking_text($booking),
        'subscription' => pg_order_subscriptions_not_restarted_text(pg_order_subscriptions_stopped_count($order_id)),
        'access'       => pg_order_cancelled_before_access_text($found['before'] ?? array()),
        'gift_cards'   => pg_order_cancelled_before_cards_text($found['before'] ?? array()),
        'preorder'     => pg_preorder_restore_notice($found['preorder_over'] ?? ''),
        'erp_money'    => pg_order_restore_erp_money_text($found['erp'] ?? array()),
        'erp_invoice'  => pg_order_restore_erp_invoice_text($found['erp'] ?? array()),
    );

    if ($restored) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_key_code.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');

        $texts['key_code'] = pg_order_key_code_elsewhere_text($order_id);
        $texts['withdrawal'] = pg_withdrawal_restored_text($order_id);
        // The restore stands without the e-mail to the customer; staff tell
        // them another way.
        $texts['mail'] = pg_order_state_restored_unsent($order_id)
            ? lang('The e-mail that tells the customer that the order stands could not be sent. Tell the customer yourself.')
            : '';
    }

    $events = array_values(array_unique(array_column($found['places'] ?? array(), 'event_id')));
    $names = array(
        'stock'        => array('product' => 0),
        'places'       => array('calendar_event' => (count($events) === 1) ? (int) $events[0] : 0),
        'booking'      => array('booking' => (int) ($booking['id'] ?? 0)),
        'subscription' => array('subscription' => 0),
        'preorder'     => array('product' => 0),
        'erp_money'    => array('receipt' => 0),
        'erp_invoice'  => array('invoice' => 0),
    );
    $sentences = array();

    foreach (array_filter($texts, 'strlen') as $kind => $text) {
        $sentences[] = array(
            'kind'    => $kind,
            'warning' => !in_array($kind, array('subscription', 'access'), true),
            'text'    => $text,
            'names'   => $names[$kind] ?? array(),
            'html'    => h($text) . ((($kind === 'booking') && ($user !== null)) ? pg_order_restore_booking_link($booking, $user) : ''),
        );
    }

    return $sentences;
}

/**
 * The link to the booking for who may open it, '' for anybody else.
 *
 * @param array $facts pg_booking_deposit_of_order()
 * @param array $user  validate_user()
 * @return string HTML
 */
function pg_order_restore_booking_link(array $facts, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    return pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($user), $facts['staff_id'])
        ? ' <a href="edit_booking.php?id=' . (int) $facts['id'] . '">' . h(lang('Open the booking')) . '</a>'
        : '';
}
