<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow's e-mail box fills in a run a subscription's event
 * started: the fields a campaign profile on the same moment fills, from the
 * subscription as it stands when the mail goes (pg_subscription_mail_fields()),
 * with the link to update the card and the one to confirm a charge, and what
 * a price change or a change of the goods brings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

/**
 * The order a subscription started with: whose record a run about it reads
 * when its customer has no contact. 0 when the subscription is gone.
 *
 * @param array $payload the event's data (id is the subscription)
 * @return int
 */
function ws_flow_mail_subscription_order($payload)
{
    $id = (int) ($payload['id'] ?? 0);

    if (($id <= 0) || !function_exists('pg_subscriptions_ready') || !pg_subscriptions_ready()) {
        return 0;
    }

    return (int) db_value("SELECT order_id FROM subscriptions WHERE id = '" . $id . "'");
}

/**
 * Who a mail about a subscription goes to: the account's address as it is
 * now, else the record's (pg_subscription_mail_send()), and the language of
 * the subscription's orders.
 *
 * @param array  $payload the event's data
 * @param string $email   the address on the record the run is about
 * @return array email, language ('' for the site's own); the address alone
 *               when the subscription is gone
 */
function ws_flow_mail_subscription_person($payload, $email)
{
    $id = (int) ($payload['id'] ?? 0);
    $row = (($id > 0) && pg_subscriptions_ready()) ? db_item("SELECT * FROM subscriptions WHERE id = '" . $id . "'") : null;

    if (!is_array($row)) {
        return array('email' => (string) $email);
    }

    $account = pg_subscription_account_email($row);

    return array(
        'email'    => ($account !== '') ? $account : (string) $email,
        'language' => pg_auto_campaign_order_language(pg_subscription_mail_order_id($row, (int) ($payload['order_id'] ?? 0))),
    );
}

/**
 * The fields of one mail, or why none is sent.
 *
 * @param string $event
 * @param array  $payload the event's data
 * @param array  $owner   the flow's owner, whose right to the order is asked
 *                        as it is now
 * @param array  $to      person, copied (ws_flow_mail_family())
 * @param int    $now
 * @return array ws_flow_mail_family()
 */
function ws_flow_mail_subscription_build($event, $payload, $owner, $to, $now)
{
    $id = (int) ($payload['id'] ?? 0);
    $row = (($id > 0) && pg_subscriptions_ready()) ? db_item("SELECT * FROM subscriptions WHERE id = '" . $id . "'") : null;
    $first = is_array($row) ? pg_subscription_renewal_first_order($row) : null;

    // Only the customer's own mail stops: a notice to anybody else says what
    // happened, whatever became of the order.
    if (empty($to['person']) && (!$first || !ws_step_record_get_read($owner, 'order', (int) $row['order_id']))) {
        return array('fields' => ws_flow_mail_subscription_empty_fields($event));
    }

    if (!$first) {
        return array('not_due' => lang('The subscription or the order it began with is no longer there, so nothing was sent.'));
    }

    if (!ws_step_record_get_read($owner, 'order', (int) $row['order_id'])) {
        return array('not_due' => lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.'));
    }

    $row['vat_id'] = (string) ($first['vat']['id'] ?? '');
    $told = ws_flow_mail_subscription_told($event, $payload, $row);

    if (!empty($to['person']) && ($told['not_due'] !== '')) {
        return array('not_due' => $told['not_due']);
    }

    $order_id = (int) ($payload['order_id'] ?? 0);
    $newest = pg_subscription_last_events(array($id), "kind IN ('card_unknown', 'card_moved', 'renewed', 'renewal_failed', 'renewal_pending', 'renewal_unclear', 'confirm_needed', 'status_ended')")[$id] ?? null;
    $links = ws_flow_mail_subscription_links($event, $row, $newest, $to);

    $context = array(
        'product_name' => (string) pg_tr_data_text((string) db_value("SELECT " . pg_subscription_product_name_sql() . "
            FROM subscriptions AS s
            LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
            LEFT JOIN products AS p ON p.id = s.product_id
            WHERE s.id = '" . $id . "'")),
        'quantity'     => (int) ($first['item']['quantity'] ?? 0),
        'order_number' => ($order_id > 0) ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'") : '',
        'card_url'     => $links['card'] ? pg_subscription_card_url($id, $now) : '',
        'confirm_url'  => $links['confirm'],
    );

    return array(
        'fields'       => array_merge(ws_flow_mail_subscription_fields($event, array('amount' => $told['amount']) + $row, $context, $newest), $told['fields']),
        'unless_named' => !empty($to['person']) ? array_values(array_intersect_key(array(
            'subscription.failed'        => 'subscription_card_reason',
            'subscription.price_changed' => 'subscription_change_reason',
            'subscription.updated'       => 'subscription_change_reason',
        ), array($event => 1))) : array(),
        'not_due'      => '',
    );
}

/**
 * What a mail about a price change or a change says beside the subscription's
 * own fields, as the profile's mail does (pg_subscription_mail_send()), from
 * the events as they stand now.
 *
 * @param string $event
 * @param array  $payload the event's data
 * @param array  $row     the subscriptions row, with vat_id
 * @return array amount (what the mail names as the amount, minor units),
 *               fields, not_due (why the customer is not written to, '' when
 *               they are)
 */
function ws_flow_mail_subscription_told($event, $payload, $row)
{
    $id = (int) $row['id'];
    $told = array('amount' => (int) $row['amount'], 'fields' => array(), 'not_due' => '');
    $runs = in_array((string) $row['status'], array('active', 'past_due', 'paused'), true);

    if ((string) $event === 'subscription.price_changed') {
        // A change settles every notice before it, and a row that has stopped
        // is charged none.
        $notice = db_item("SELECT kind, amount, detail FROM subscription_events
            WHERE (subscription_id = '" . $id . "') AND " . pg_subscription_price_told_sql() . " ORDER BY id DESC LIMIT 1");
        $stands = is_array($notice) && ((string) $notice['kind'] === 'price_notice') && $runs;

        if ($stands) {
            $told['amount'] = pg_subscription_price_before($row, pg_subscription_price_notices($id));
        } else {
            $told['not_due'] = lang('The price change the customer was to be told of no longer applies, so nothing was sent.');
        }

        $told['fields'] = pg_subscription_price_mail_fields($row, $stands ? $notice : null);
    } elseif (((string) $event === 'subscription.updated') && !$runs) {
        // Cancelled or ended since: no charge is to come.
        $told['fields'] = pg_subscription_price_mail_fields($row, null);
    } elseif ((string) $event === 'subscription.updated') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');

        $row += (array) call_user_func(pg_subscription_change_io()['read'], $id);
        $told['amount'] = pg_subscription_change_due($row);
        $moved = (string) ($payload['moved_from_date'] ?? '');

        // Said only until the next charge or the next skip.
        if (($moved !== '') && ((string) (pg_subscription_last_events(array($id), "kind IN ('renewed', 'skipped', 'skip_taken_back')")[$id]['kind'] ?? '') !== 'skip_taken_back')) {
            $moved = '';
        }

        $told['fields'] = pg_subscription_change_mail_fields($row, $moved);
    }

    return $told;
}

/**
 * The fields of a mail that may tell nothing of the subscription: each there
 * and empty, so no name stays as typed and a [[...||...]] block takes its else
 * part. The order's number is left to the event's own value of that name.
 * Pure.
 *
 * @param string $event
 * @return array replace_variables() fields
 */
function ws_flow_mail_subscription_empty_fields($event)
{
    $told = in_array((string) $event, array('subscription.price_changed', 'subscription.updated'), true) ? pg_subscription_price_mail_fields(array(), null) : array();

    return array_values(array_filter(array_merge(ws_flow_mail_subscription_fields($event, array(), array(), null), $told), function ($field) {
        return $field['name'] !== 'order_number';
    }));
}

/**
 * Which links a mail carries. Both open the customer's payment without a
 * sign-in, so only a mail to the customer alone gets them, and only in a run
 * a failed charge started: the card's while the subscription still runs, the
 * confirmation's while the newest event asks for it. Pure.
 *
 * @param string     $event
 * @param array      $row    the subscriptions row
 * @param array|null $newest its newest renewal event
 * @param array      $to     person, copied
 * @return array card (bool), confirm (address, '' for none)
 */
function ws_flow_mail_subscription_links($event, $row, $newest, $to)
{
    if (((string) $event !== 'subscription.failed') || empty($to['person']) || !empty($to['copied'])) {
        return array('card' => false, 'confirm' => '');
    }

    return array(
        'card'    => in_array((string) ($row['status'] ?? ''), array('active', 'past_due', 'paused'), true),
        'confirm' => pg_subscription_customer_confirm_url($row, $newest),
    );
}

/**
 * The fields, every one always there (empty when it has nothing to say).
 * Pure but for the site's number separators and lang().
 *
 * @param string     $event
 * @param array      $row     the subscriptions row
 * @param array      $context pg_subscription_mail_fields()
 * @param array|null $newest  its newest renewal event
 * @return array replace_variables() fields, `link` on the two links
 */
function ws_flow_mail_subscription_fields($event, $row, $context, $newest)
{
    $unknown = ((string) $event === 'subscription.failed') && ((string) ($newest['kind'] ?? '') === 'card_unknown');
    $fields = array_merge(pg_subscription_mail_fields($row, $context), array(
        array('name' => 'subscription_card_reason', 'data' => $unknown ? pg_subscription_card_unknown_text() : '', 'type' => ''),
    ));

    return array_map(function ($field) {
        return in_array($field['name'], array('subscription_card_url', 'subscription_confirm_url'), true) ? $field + array('link' => true) : $field;
    }, $fields);
}

/**
 * The fields "Add value" offers for a start: those the event can fill, with
 * the profile form's words for what each holds.
 *
 * @param string $event
 * @return array of array key, label, word
 */
function ws_flow_mail_subscription_words($event)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

    $labels = array(
        'subscription_product'     => lang('Product'),
        'subscription_quantity'    => lang('Quantity'),
        'subscription_amount'      => lang('Amount'),
        'subscription_next_date'   => lang('Next charge'),
        'subscription_card_url'    => lang('Card link'),
        'subscription_card_reason' => lang('Why the card is needed'),
        'subscription_confirm_url' => lang('Confirmation link'),
        'order_number'             => lang('Order number'),
        'subscription_new_amount'  => lang('New amount'),
        'subscription_new_date'    => lang('The day the new amount starts'),
        'subscription_change_reason' => lang('Reason'),
    );
    $told = array('subscription.price_changed', 'subscription.updated');
    $only = array(
        'subscription_card_url'    => array('subscription.failed'),
        'subscription_card_reason' => array('subscription.failed'),
        'subscription_confirm_url' => array('subscription.failed'),
        'order_number'             => array('subscription.renewed'),
        'subscription_new_amount'  => $told,
        'subscription_new_date'    => $told,
        'subscription_change_reason' => $told,
    );
    $words = array();

    foreach (array_intersect_key(pg_email_campaign_profile_subscription_fields(), $labels) as $key => $meaning) {
        if (in_array($event, $only[$key] ?? array($event), true)) {
            $words[] = array('key' => $key, 'label' => $labels[$key], 'word' => $meaning);
        }
    }

    return $words;
}
