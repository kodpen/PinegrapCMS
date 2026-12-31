<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow's e-mail box fills in a run an order ready to be
 * reviewed started (order.review_due): the addresses of the review forms of
 * what its customer has not reviewed yet, as the review request campaign
 * writes them (pg_review_request_fields()), read when the mail goes, and why
 * the customer is not asked any more.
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
 * The fields of one mail, or why none is sent. A review form is on the
 * product's public page and opens nothing of the customer's, so a copy (BCC)
 * takes no address out of the customer's mail; the request itself is the
 * customer's alone, so a mail to anybody else has the fields empty.
 *
 * @param string $event
 * @param array  $payload the event's data (id is the order)
 * @param array  $owner   the flow's owner, whose right to the order is asked
 *                        as it is now
 * @param array  $to      person, copied (ws_flow_mail_family())
 * @param int    $now
 * @return array ws_flow_mail_family()
 */
function ws_flow_mail_review_build($event, $payload, $owner, $to, $now)
{
    if (empty($to['person'])) {
        return array('fields' => ws_flow_mail_review_fields(array()));
    }

    $order_id = (int) ($payload['id'] ?? 0);

    if (($order_id <= 0) || !ws_step_record_get_read($owner, 'order', $order_id)) {
        return array('not_due' => lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.'));
    }

    $refusal = ws_flow_mail_review_refusal($order_id);

    if ($refusal !== '') {
        return array('not_due' => $refusal);
    }

    // The items' names and the pages of the language the customer ordered in.
    $links = pg_auto_campaign_lang($order_id, function () use ($order_id) {
        return pg_review_request_links(
            pg_review_request_targets_left($order_id, pg_review_request_targets($order_id)),
            pg_sw_catalog_detail_page_name(0));
    });

    if (!$links) {
        return array('not_due' => lang('Nothing in the order is left to review, so nothing was sent.'));
    }

    return array('fields' => ws_flow_mail_review_fields($links));
}

/**
 * Why the customer of an order is not asked for a review now, '' when they
 * are: what withdraws a review request campaign that waits
 * (pg_review_request_cancel(), pg_shipment_correction_withdraw(),
 * pg_shipment_returned_reported()) or drops it as it is sent
 * (pg_email_campaign_account_disabled()).
 *
 * @param int $order_id
 * @return string
 */
function ws_flow_mail_review_refusal($order_id)
{
    $order_id = (int) $order_id;

    if (!pg_reviews_ready() || (pg_sw_catalog_detail_page_name(0) === '')) {
        return lang('The site takes no reviews now, so nothing was sent.');
    }

    $order = db_item(
        "SELECT
            orders.status,
            orders.billing_email_address,
            ((orders.user_id > 0) AND " . pg_review_bought_sql() . ") AS bought
        FROM orders
        WHERE orders.id = '" . $order_id . "'");

    if (is_array($order) && ((string) $order['status'] === 'cancelled')) {
        return lang('The order was cancelled, so nothing was sent.');
    }

    if (!is_array($order) || !$order['bought']) {
        return lang('The order no longer counts as bought, so nothing was sent.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    if (pg_return_order_fully_refunded($order_id) || pg_shipment_order_returned($order_id)) {
        return lang('Everything in the order was returned, so nothing was sent.');
    }

    // A carrier's label counts as shipped here from its number on: a shop
    // that does not follow its parcels never hears that the carrier has it.
    if (empty(pg_shipment_correction_state_read($order_id)['shipped'])
        && !db_value("SELECT 1 FROM shipping_tracking_numbers WHERE (order_id = '" . $order_id . "') AND (TRIM(number) != '') LIMIT 1")) {
        return lang('The order is no longer marked as shipped, so nothing was sent.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

    if (pg_email_campaign_account_disabled('order_review_request', (string) $order['billing_email_address'])) {
        return lang('The customer\'s account is disabled, so nothing was sent.');
    }

    return '';
}

/**
 * ^^review_url^^ and ^^review_links^^, both always there; the order's number
 * is the event's own value. `link` keeps the addresses out of the subject the
 * run stores. Pure.
 *
 * @param array $links pg_review_request_links(), empty for empty fields
 * @return array replace_variables() fields
 */
function ws_flow_mail_review_fields($links)
{
    $fields = array();

    foreach (pg_review_request_fields('', $links) as $field) {
        if ($field['name'] !== 'order_number') {
            $fields[] = $field + array('link' => true);
        }
    }

    return $fields;
}

/**
 * The fields "Add value" offers.
 *
 * @param string $event
 * @return array of array key, label, word
 */
function ws_flow_mail_review_words($event)
{
    return array(
        array('key' => 'review_url', 'label' => lang('Review link'), 'word' => lang('The address of the review form of the first item in the order that the customer has not reviewed.')),
        array('key' => 'review_links', 'label' => lang('Review links'), 'word' => lang('One line for each item the customer has not reviewed: its name and the address of its review form.')),
    );
}
