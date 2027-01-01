<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the card of a change says before an order is cancelled or
 * restored (ws_change_card_warning()): what happens to this order, by the
 * functions the order's own screen asks before the same press. A sentence
 * stands only where it is true for the order as it is when the card is read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

/**
 * Whether cancelling an order now mails its customer, by the conditions of
 * the cancellation itself.
 *
 * @param array $order orders row: id, type
 * @return bool
 */
function ws_order_cancel_mails($order)
{
    return pg_order_cancellation_mail_on() && pg_order_cancellation_mails_customer($order) && (pg_order_mail_address((int) $order['id']) !== '');
}

/**
 * Whether restoring a cancelled order mails its customer: the one the
 * cancellation wrote to (pg_order_state_mails_restored()).
 *
 * @param array $order orders row: id, type, order_number, cancelled_at
 * @return bool
 */
function ws_order_restore_mails($order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');

    return ((int) ($order['cancelled_at'] ?? 0) > 0)
        && pg_order_state_restored_mail_due(array('status' => 'complete') + $order, pg_order_state_cancel_mail_setting(), pg_order_mail_address((int) $order['id']))
        && !pg_order_state_cancel_mail_refused($order, (int) $order['cancelled_at']);
}

/**
 * The money of an order that is to be cancelled, in the words of the question
 * before a chain (ws_order_money_ahead()).
 *
 * @param array|null $ahead amount, where, by_itself; null when nothing goes back
 * @return string plain text, '' for null
 */
function ws_order_cancel_money_text($ahead)
{
    if ($ahead === null) {
        return '';
    }

    if ($ahead['amount'] === '') {
        return (string) $ahead['where'];
    }

    return $ahead['by_itself']
        ? $ahead['amount'] . ' – ' . $ahead['where']
        : lang(array('string' => 'To give back by hand: {var:1}.', 'vars' => array($ahead['amount']))) . ' ' . $ahead['where'];
}

/**
 * The subscriptions an order started, which end with it: each by its
 * product's name for whoever may read it, else only that one does.
 *
 * @param array $viewer
 * @param int   $order_id
 * @return string[]
 */
function ws_order_cancel_subscriptions_texts($viewer, $order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

    return array_values(array_unique(array_map(function ($row) use ($viewer) {
        return ws_change_warning_names($viewer, 'subscription', (int) $row['id'])
            ? lang(array('string' => 'The subscription to {var:1} is cancelled too: its card is not charged again.', 'vars' => array(pg_order_subscription_name($row))))
            : lang('A linked subscription is cancelled too.');
    }, pg_order_subscriptions_running((int) $order_id))));
}

/**
 * What the order gave its customer and a cancel takes back: gift cards,
 * folder access, membership days. Folders are not named.
 *
 * @param array $order orders row
 * @return string[]
 */
function ws_order_cancel_rights_texts($order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

    $id = (int) $order['id'];
    $cards = (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE (order_id = '" . $id . "') AND ((expiration_date = '0000-00-00') OR (expiration_date > '" . date('Y-m-d', strtotime('-1 day')) . "'))");
    $texts = array();

    if ($cards > 0) {
        $texts[] = lang(array('string' => 'The {var:1} gift card{suffix:1} this order issued stop working.', 'vars' => array($cards), 'suffix' => array(($cards === 1) ? '' : 's')));
    }

    if (pg_order_folder_access_back(pg_order_folder_access_lines($id), pg_order_rights_user_id($order), $id)) {
        $texts[] = lang('The folder access this order gave is taken back.');
    }

    $membership = pg_order_membership_back($id);
    $day = function ($date) {
        return html_entity_decode(strip_tags((string) prepare_form_data_for_output((string) $date, 'date')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $line = ($membership['action'] === 'update')
        ? pg_order_membership_cancel_effect('update', $day($membership['end']), $day($membership['expiration_date']))
        : pg_order_membership_cancel_effect($membership['action'], '', '');

    if ($line !== null) {
        $texts[] = lang($line['text']);
    }

    return $texts;
}

/**
 * What cancelling the order does, for the card of a change still waiting.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values the change's fields: restock, restock_sent, cancel_booking
 * @param bool  $step   a step of a chain: the question before the chain names
 *                      its money, less what the other steps give back
 * @return string plain text, '' for an order a cancel does not reach any more
 */
function ws_order_cancel_warning($viewer, $order_id, $values, $step = false)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || in_array((string) ($order['status'] ?? ''), array('', 'cancelled', 'incomplete'), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_ahead.php');

    return implode(' ', array_filter(array_merge(
        array(
            $step ? '' : ws_order_cancel_money_text(ws_order_money_ahead((int) $order_id)),
            ws_order_cancel_mails($order) ? lang('The customer gets an e-mail.') : lang('No e-mail is sent.'),
        ),
        ws_order_cancel_subscriptions_texts($viewer, (int) $order_id),
        ws_order_cancel_rights_texts($order),
        array(
            ws_order_restock_warning((int) $order_id, $values),
            ws_order_booking_warning($viewer, (int) $order_id, $values),
        )
    ), 'strlen'));
}

/**
 * What restoring a cancelled order does and cannot give back, for the card of
 * a change still waiting: the list of Restore Order's question. A sentence
 * that names a record this reader may not read is left out, and it is said
 * that there is more.
 *
 * @param array  $viewer
 * @param int    $order_id
 * @param string $to       the status the change asks for
 * @return string plain text, '' where the change restores nothing
 */
function ws_order_restore_warning($viewer, $order_id, $to)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || (pg_order_status_move((string) ($order['status'] ?? ''), (string) $to) !== 'restore') || pg_order_restore_refused((int) $order_id)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

    $texts = array(ws_order_restore_mails($order) ? lang('The customer gets an e-mail.') : lang('No e-mail is sent.'));
    $more = false;

    foreach (pg_order_restore_sentences((int) $order_id, pg_order_restore_preview((int) $order_id)) as $said) {
        $reads = true;

        foreach ($said['names'] as $kind => $id) {
            $reads = $reads && ws_change_warning_names($viewer, $kind, (int) $id);
        }

        $more = $more || !$reads;

        if ($reads) {
            $texts[] = $said['text'];
        }
    }

    if ($more) {
        $texts[] = lang('Restore Order on the order\'s screen lists what else it cannot give back.');
    }

    return implode(' ', $texts);
}
