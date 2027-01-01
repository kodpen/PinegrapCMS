<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the e-mail box of a flow writing to the person of the run's
 * record (recipient record_person): an order's customer, a submitted form's
 * sender, a booking's guest, a received e-mail's sender, a contact, the
 * customer of an ERP sales quote (flow_quote_person.php). The address is read from the record, never typed, with the flow owner's
 * rights as they stand when the box runs. A purpose says why it writes:
 * info needs no consent; marketing goes only to an address whose contact
 * agreed to marketing e-mail (contacts.opt_in, as campaigns read it), not
 * refused in İYS nor blocked by bounces, and carries the campaigns'
 * preferences and unsubscribe link. A person it may not write to leaves the
 * box done with nothing sent and the reason in the run.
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
 * The recipients an e-mail box writes to: the addresses typed in to, or the
 * person of the run's record.
 *
 * @return string[]
 */
function ws_flow_mail_recipients()
{
    return array('typed', 'record_person');
}

/**
 * Why an e-mail box writes to the record's person: info (an answer, a
 * reminder; no consent needed) or marketing (consent needed).
 *
 * @return string[]
 */
function ws_flow_mail_purposes()
{
    return array('info', 'marketing');
}

/**
 * Which record a run is about, as the person it writes to is read from: a
 * run started by hand or for a customer who stopped ordering keeps its
 * contact; one started by an event names the event's record
 * (ws_events_record_of()); a received e-mail its conversation; a calendar
 * event's reservation, whose record is the event, its contact, else its
 * order; a subscription whose customer has no contact, the order it began
 * with, read from its row. Pure but for that one read.
 *
 * @param string $subject_type the run's subject_type
 * @param int    $subject_id   the run's subject_id
 * @param array  $context      ws_flow_run_context()
 * @return array kind (order, form, booking, contact, erp_quote, mail; '' for
 *               none), id
 */
function ws_flow_mail_person_source($subject_type, $subject_id, $context)
{
    $event = (string) ($context['event'] ?? '');

    // A run an event started keeps its person's contact as its subject
    // (flow_leave.php); its record still names the address, as before.
    if (((string) $subject_type === 'contact') && ((int) $subject_id > 0) && ($event === '')) {
        return array('contact', (int) $subject_id);
    }

    $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();

    if ($event === 'workspace.mail.received') {
        $id = (int) ($payload['conversation_id'] ?? 0);

        return ($id > 0) ? array('mail', $id) : array('', 0);
    }

    // A reservation is about the calendar event, which has nobody: its
    // person is the one who reserved, as a campaign profile wrote to them.
    if ($event === 'calendar_event.reserved') {
        if ((int) ($payload['contact_id'] ?? 0) > 0) {
            return array('contact', (int) $payload['contact_id']);
        }

        return ((int) ($payload['order_id'] ?? 0) > 0) ? array('order', (int) $payload['order_id']) : array('', 0);
    }

    if (($event !== '') && function_exists('ws_events_record_of')) {
        $record = ws_events_record_of($event, $payload);

        if (in_array($record[0], array('order', 'form', 'booking', 'contact', 'erp_quote'), true) && ((int) $record[1] > 0)) {
            return array($record[0], (int) $record[1]);
        }
    }

    if ((strpos($event, 'subscription.') === 0) && function_exists('ws_flow_mail_subscription_order')) {
        $id = ws_flow_mail_subscription_order($payload);

        return ($id > 0) ? array('order', $id) : array('', 0);
    }

    return array('', 0);
}

/**
 * Whether the record's person is the buyer of an order a marketplace sold
 * (orders.type 'marketplace'). The marketplace tells its own buyer, and the
 * address and phone on the order may be its relay, so the e-mail, SMS and
 * WhatsApp boxes write nothing to them, as the shop's own mails do not
 * (pg_order_cancellation_mails_customer()). Pure.
 *
 * @param string     $kind ws_flow_mail_person_source() kind
 * @param array|null $row  the record's row; an order's with its type
 * @return bool
 */
function ws_flow_marketplace_buyer($kind, $row)
{
    return ((string) $kind === 'order') && is_array($row) && !pg_order_cancellation_mails_customer($row);
}

/**
 * Why nothing went to such a buyer, as the run and a try say it in each of
 * the three boxes.
 *
 * @return string
 */
function ws_flow_marketplace_buyer_line()
{
    return lang('A marketplace sold this order and tells its buyer itself, so nothing was sent.');
}

/**
 * Whether the booking or the order a run was started for was cancelled while
 * the run waited, so that it writes to its person no more. A run that read
 * the record as cancelled (its "Read a record" box) knows, and writes what
 * its flow has for that case. Pure.
 *
 * @param string   $event  the event that started the run
 * @param int      $id     the booking or the order
 * @param string   $status its status now
 * @param string[] $reads  results (JSON) of the run's boxes that are done
 * @return bool
 */
function ws_flow_cancelled_since($event, $id, $status, array $reads)
{
    // The field that tells what a box read: a booking and an order may share
    // a number.
    $fields = array(
        'booking.created'       => 'service',
        'booking.confirmed'     => 'service',
        'booking.rescheduled'   => 'service',
        'order.created'         => 'order_number',
        'order.product_ordered' => 'order_number',
    );

    if (!isset($fields[(string) $event]) || ((string) $status !== 'cancelled')) {
        return false;
    }

    foreach ($reads as $read) {
        $data = json_decode((string) $read, true)['data'] ?? null;

        if (is_array($data) && isset($data[$fields[(string) $event]]) && ((int) ($data['record_id'] ?? 0) === (int) $id) && (($data['status'] ?? '') === 'cancelled')) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a flow asked about the status its start tells on the way to a box:
 * a Condition on it stands before the box, whichever way it answered. Pure.
 *
 * @param array      $graph
 * @param string     $node_id the box
 * @param array|null $passed  node id => anything, the boxes the run came by;
 *                            null to go by the drawing alone
 * @return bool
 */
function ws_flow_status_asked($graph, $node_id, $passed = null)
{
    $into = array();

    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        $into[(string) $edge['to']][] = (string) $edge['from'];
    }

    $before = ws_flow_boxes_before($into, (string) $node_id);

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $id = (string) ($node['id'] ?? '');

        if (((string) ($node['kind'] ?? '') === 'condition') && isset($before[$id]) && (($passed === null) || isset($passed[$id]))
            && (preg_match('/\{\{trigger\.status(?:_text)?[|}]/', (string) ($node['config']['rule']['ref'] ?? '')) === 1)) {
            return true;
        }
    }

    return false;
}

/**
 * Why a run a calendar reservation, a booking, an order, an ordered product
 * or a failed renewal started writes to its person no more, as the e-mail,
 * SMS and WhatsApp boxes say it: a reminder waits for days, and the date,
 * the place or the order may be gone by then.
 *
 * @param array $context ws_flow_run_context()
 * @param array $run     ws_flow_runs row, with status_asked
 *                       (ws_flow_status_asked()) from a box; a trial of the
 *                       whole flow has id 0 and tried_reads, the results
 *                       (JSON) of the boxes before (ws_flow_box_try())
 * @return string '' when it may write, or for a run of another start
 */
function ws_flow_reservation_over_line($context, $run = array())
{
    $event = (string) ($context['event'] ?? '');
    $run_id = (int) ($run['id'] ?? 0);
    $booking = (strpos($event, 'booking.') === 0);

    // A product's follow-up too, as a campaign profile's is withdrawn with
    // its order (pg_order_state_mails_withdraw()).
    if ($booking || in_array($event, array('order.created', 'order.product_ordered'), true)) {
        $id = (int) ($context['event_payload']['id'] ?? 0);
        $status = (string) db_value("SELECT status FROM " . ($booking ? 'bookings' : 'orders') . " WHERE id = '" . $id . "'");
        $reads = (($status === 'cancelled') && ($run_id > 0))
            ? (array) db_values("SELECT result FROM ws_flow_run_steps WHERE run_id = '" . $run_id . "' AND status = 'done'") : (array) ($run['tried_reads'] ?? array());

        if (!ws_flow_cancelled_since($event, $id, $status, $reads)) {
            return '';
        }

        return $booking ? lang('The booking was cancelled, so nothing was sent.') : lang('The order was cancelled, so nothing was sent.');
    }

    // The failure that ended the subscription: its customer is told of the
    // end alone, as by a campaign profile (pg_subscription_mail_action()). A
    // flow that asked about the status before the box has words for it.
    if ($event === 'subscription.failed') {
        return (((string) ($context['event_payload']['status'] ?? '') === 'ended') && empty($run['status_asked']))
            ? lang('The failed charge ended the subscription, so nothing was sent. To write about the end as well, put a Condition on the Status of the start before this box.') : '';
    }

    // A record an order made: its order cancelled or its ticket given back
    // since the run began.
    if (((string) ($context['event'] ?? '') === 'form.submitted') && ((int) ($context['event_payload']['order_item_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
        $form_id = (int) ($context['event_payload']['id'] ?? 0);

        return in_array(pg_order_made_states(array($form_id))[$form_id]['state'] ?? '', array('order_cancelled', 'given_back'), true)
            ? lang('The order was cancelled or its ticket given back, so nothing was sent.') : '';
    }

    if ((string) ($context['event'] ?? '') !== 'calendar_event.reserved') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    switch (pg_calendar_event_reservation_over((array) ($context['event_payload'] ?? array()))) {
        case 'gone':
            return lang('The reserved date no longer takes place, so nothing was sent.');

        case 'given_back':
            return lang('The reserved place was given back, so nothing was sent.');
    }

    return '';
}

/**
 * Whether a box's words tell how many places the line that started its run
 * reserved: named in the box itself, or in a box whose value it takes. Pure.
 *
 * @param array  $graph
 * @param string $node_id
 * @return bool
 */
function ws_flow_box_tells_places($graph, $node_id)
{
    $nodes = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $nodes[(string) ($node['id'] ?? '')] = (string) json_encode($node['config'] ?? array());
    }

    $asked = array();
    $ask = array((string) $node_id);

    while (!empty($ask)) {
        $id = array_shift($ask);

        if (isset($asked[$id]) || !isset($nodes[$id])) {
            continue;
        }

        $asked[$id] = true;

        if (preg_match('/\{\{trigger\.(?:quantity|places)[|}]|\^\^quantity\^\^/', $nodes[$id]) === 1) {
            return true;
        }

        preg_match_all('/\{\{node\.([A-Za-z0-9_-]+)\./', $nodes[$id], $named);
        $ask = array_merge($ask, $named[1]);
    }

    return false;
}

/**
 * Why a box writes nothing to the person of a calendar reservation, as the
 * e-mail, SMS and WhatsApp boxes say it: each line of an order starts a run
 * of its own, and an adult's and a child's ticket for the same date are two
 * lines, so the same box of the other line's run has already sent them these
 * words. A box that tells the places of its line writes for each, as the
 * words differ.
 *
 * @param array  $run     ws_flow_runs row
 * @param array  $graph   the run's graph
 * @param string $node_id the box
 * @return string '' when it may write, or for a run of another start
 */
function ws_flow_reservation_told_line($run, $graph, $node_id)
{
    $context = ws_flow_run_context($run);
    $about = (array) ($context['event_payload'] ?? array());
    $order_id = (int) ($about['order_id'] ?? 0);

    if (((string) ($context['event'] ?? '') !== 'calendar_event.reserved') || ($order_id <= 0) || ws_flow_box_tells_places($graph, $node_id)) {
        return '';
    }

    foreach ((array) db_items("SELECT ws_flow_runs.context, ws_flow_run_steps.result FROM ws_flow_runs
        INNER JOIN ws_flow_run_steps ON ws_flow_run_steps.run_id = ws_flow_runs.id
        WHERE ws_flow_runs.subject_type = '" . e((string) ($run['subject_type'] ?? '')) . "' AND ws_flow_runs.subject_id = '" . (int) ($run['subject_id'] ?? 0) . "'
            AND ws_flow_runs.flow_id = '" . (int) ($run['flow_id'] ?? 0) . "' AND ws_flow_runs.id <> '" . (int) ($run['id'] ?? 0) . "'
            AND ws_flow_run_steps.node_id = '" . e((string) $node_id) . "' AND ws_flow_run_steps.status = 'done'
        ORDER BY ws_flow_runs.id DESC LIMIT 200") as $row) {
        $other = ws_flow_run_context($row);
        $line = (array) ($other['event_payload'] ?? array());
        $sent = json_decode((string) $row['result'], true);

        if (((string) ($other['event'] ?? '') === 'calendar_event.reserved')
            && ((int) ($line['order_id'] ?? 0) === $order_id)
            && ((int) ($line['id'] ?? 0) === (int) ($about['id'] ?? 0))
            && ((int) ($line['recurrence_number'] ?? 0) === (int) ($about['recurrence_number'] ?? 0))
            && ((int) ($sent['data']['sent'] ?? 0) + (int) ($sent['data']['emailed'] ?? 0) > 0)) {
            return lang('These words already went out for the same date of the order, so nothing was sent.');
        }
    }

    return '';
}

/**
 * Why a run a site form's submission started writes nothing to its sender,
 * as the e-mail, SMS and WhatsApp boxes say it: the address typed in the
 * form was over its limit for the day (pg_cf_address_limit_outcome()), so
 * somebody may be typing it who is not its owner.
 *
 * @param array $context ws_flow_run_context()
 * @return string '' when it may write
 */
function ws_flow_address_held_line($context)
{
    return !empty($context['event_payload']['address_held'])
        ? lang('The address had already been used as often as the site allows in a day, so nothing was sent to it.') : '';
}

/**
 * The person of a run's record the flow's owner may reach: their address
 * and contact, or none with why not (the buyer of an order a marketplace
 * sold among them). A sales quote's customer comes with the language they
 * are written to in, and gets marketing only through their account's contact.
 * A subscription's customer is written to at their account's address, in the
 * language of the subscription's orders; so is the holder of bought access
 * that ends soon. A review request and a product's follow-up are in the
 * order's language.
 *
 * @param array $owner     the flow's owner, on the staff
 * @param array $run       ws_flow_runs row
 * @param bool  $marketing whether what is written is marketing
 * @return array email, contact_id, error ('' when found); a quote's, a
 *               subscription's, an ending access's, a left cart's and store
 *               credit's with language
 */
function ws_flow_mail_person($owner, $run, $marketing = false)
{
    $source = ws_flow_mail_person_source((string) ($run['subject_type'] ?? ''), (int) ($run['subject_id'] ?? 0), ws_flow_run_context($run));
    $none = array('email' => '', 'contact_id' => 0, 'error' => lang('The run is about no order, form, booking, contact, sales quote or e-mail with a person to write to.'));
    $out = lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.');
    list($kind, $id) = $source;
    $language = array();

    // Store credit is an account's, and an account may have no contact.
    if (($kind === '') && (strpos((string) (ws_flow_run_context($run)['event'] ?? ''), 'credit.') === 0) && !empty($owner['ecommerce'])) {
        $person = ws_flow_mail_credit_person((array) (ws_flow_run_context($run)['event_payload'] ?? array()), '');

        return filter_var($person['email'], FILTER_VALIDATE_EMAIL) ? array('contact_id' => 0, 'error' => '') + $person : $none;
    }

    if ($kind === '') {
        return $none;
    }

    $over = ws_flow_reservation_over_line(ws_flow_run_context($run), $run);
    $over = ($over !== '') ? $over : ws_flow_address_held_line(ws_flow_run_context($run));

    if ($over !== '') {
        return array('error' => $over) + $none;
    }

    if ($kind === 'mail') {
        $row = db_item("SELECT c.customer_email, c.contact_id, c.channel_id FROM ws_mail_conversations c WHERE c.id = '" . (int) $id . "'");
        $channel = is_array($row) ? db_item("SELECT * FROM ws_channels WHERE id = '" . (int) $row['channel_id'] . "'") : null;

        if (!is_array($row) || !is_array($channel) || !ws_can_read_channel(ws_rights_for_id((int) $owner['id']), $channel)) {
            return array('error' => $out) + $none;
        }

        $email = (string) $row['customer_email'];
        $contact_id = pg_contact_since_of('ws_mail_conversations', $id, $row['contact_id']);
    } elseif ($kind === 'erp_quote') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quote_person.php');
        $person = ws_flow_quote_person($owner, $id);

        if ($person === null) {
            return array('error' => $out) + $none;
        }

        if ($marketing && ($person['contact_id'] <= 0)) {
            return array('error' => ws_flow_quote_marketing_line()) + $none;
        }

        $email = $person['email'];
        $contact_id = $person['contact_id'];
        $language = array('language' => $person['language']);
    } else {
        if (!ws_step_record_get_read($owner, $kind, $id)) {
            return array('error' => $out) + $none;
        }

        switch ($kind) {
            case 'order':
                $row = db_item("SELECT billing_email_address AS email, contact_id, type FROM orders WHERE id = '" . (int) $id . "'");

                if (ws_flow_marketplace_buyer($kind, $row)) {
                    return array('error' => ws_flow_marketplace_buyer_line()) + $none;
                }

                if (is_array($row)) {
                    $row['contact_id'] = pg_contact_since_of('orders', $id, $row['contact_id']);
                }

                break;

            case 'form':
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
                $row = array('email' => (string) get_submitter_email_address((int) $id), 'contact_id' => pg_contact_since_of('forms', $id, (int) db_value("SELECT contact_id FROM forms WHERE id = '" . (int) $id . "'")));
                break;

            case 'booking':
                $row = db_item("SELECT email, name, user_id FROM bookings WHERE id = '" . (int) $id . "'");

                if (is_array($row)) {
                    // A booking holds no contact: its name and account tell
                    // apart people who share an address.
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
                    $row['contact_id'] = pg_contact_of_person($row['email'], $row['name'], (int) $row['user_id']);
                }

                break;

            default:
                $row = db_item("SELECT email_address AS email, id AS contact_id FROM contacts WHERE id = '" . (int) $id . "'");
        }

        $email = is_array($row) ? (string) $row['email'] : '';
        $contact_id = is_array($row) ? (int) $row['contact_id'] : 0;
        $context = ws_flow_run_context($run);

        // What the software adds to the mail, and a page it sends, are in the
        // language the customer ordered in.
        if (in_array((string) ($context['event'] ?? ''), array('order.review_due', 'order.product_ordered'), true) && function_exists('pg_auto_campaign_order_language')) {
            $language = array('language' => pg_auto_campaign_order_language((int) $id));
        }

        if ((strpos((string) ($context['event'] ?? ''), 'subscription.') === 0) && function_exists('ws_flow_mail_subscription_person')) {
            $person = ws_flow_mail_subscription_person((array) ($context['event_payload'] ?? array()), $email);
            $email = $person['email'];
            $language = array_intersect_key($person, array('language' => true));
        }

        if (((string) ($context['event'] ?? '') === 'access.ending') && function_exists('ws_flow_mail_access_person')) {
            $person = ws_flow_mail_access_person((array) ($context['event_payload'] ?? array()), $email, $contact_id);
            $email = $person['email'];
            $contact_id = $person['contact_id'];
            $language = array('language' => $person['language']);
        }

        if ((($context['event'] ?? '') === 'order.abandoned') && function_exists('ws_flow_mail_cart_person')) {
            $person = ws_flow_mail_cart_person((array) ($context['event_payload'] ?? array()));
            $email = $person['email'];
            $contact_id = $person['contact_id'];
            $language = array('language' => $person['language']);
        }

        if ((strpos((string) ($context['event'] ?? ''), 'credit.') === 0) && function_exists('ws_flow_mail_credit_person')) {
            $person = ws_flow_mail_credit_person((array) ($context['event_payload'] ?? array()), $email);
            $email = $person['email'];
            $language = array('language' => $person['language']);
        }
    }

    $email = trim($email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return array('error' => lang('The person of the record the run is about has no e-mail address.')) + $none;
    }

    return array('email' => $email, 'contact_id' => $contact_id, 'error' => '') + $language;
}

/**
 * Builds what the software adds to a box's e-mail (its page, its footer) in
 * the language the record's person is written to in, when the action names
 * one; else as the request is.
 *
 * @param array    $action language: a site language, '' for the site's own
 * @param callable $build
 * @return mixed what $build returns
 */
function ws_flow_mail_in_language($action, callable $build)
{
    if (!isset($action['language'])) {
        return $build();
    }

    return ((string) $action['language'] === '') ? pg_site_lang($build) : pg_tr_hold_language((string) $action['language'], $build);
}

/**
 * Why marketing e-mail may not go to an address, '' when it may: as a
 * campaign's commercial mail, a contact with the address agreed to it
 * (contacts.opt_in), İYS has no refusal for it, and no bounce or complaint
 * blocks it.
 *
 * @param string $email
 * @return string
 */
function ws_flow_mail_marketing_refusal($email)
{
    // The İYS check lives in the İYS client, which the flow run path does not
    // load on its own; without it the refusal would be skipped silently.
    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

    if (!(bool) db_value("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', (string) $email) . " AND opt_in = '1' LIMIT 1")) {
        return lang('The person has not agreed to marketing e-mail, so none was sent.');
    }

    if (pg_iys_email_refused($email)) {
        return lang('The person refused marketing e-mail in İYS, so none was sent.');
    }

    if (function_exists('pg_mail_address_blocked') && pg_mail_address_blocked($email)) {
        return lang('The address bounced or complained before, so no marketing e-mail was sent.');
    }

    return '';
}

/**
 * Why a marketing e-mail about a delivered order is not sent by a run the
 * delivery started, '' when it may be: the days waited since then may have
 * changed the order, and one order may be announced as delivered more than
 * once (several addresses, a delivery taken back and entered again). Pure.
 *
 * @param array   $order  status, returned (every unit returned and
 *                        refunded), delivered (still marked so): both bool
 * @param int     $run_id this run
 * @param array[] $others the flow's other runs about the same order: id,
 *                        open, sent (this box sent its e-mail there)
 * @return string
 */
function ws_flow_mail_delivery_reason($order, $run_id, $others)
{
    if ((string) $order['status'] === 'cancelled') {
        return lang('The order was cancelled, so nothing was sent.');
    }

    if (!empty($order['returned'])) {
        return lang('Everything in the order was returned, so nothing was sent.');
    }

    if (empty($order['delivered'])) {
        return lang('The order is no longer marked as delivered, so nothing was sent.');
    }

    foreach ((array) $others as $other) {
        if (!empty($other['sent'])) {
            return lang('This e-mail already went out for the same order, so nothing was sent.');
        }
    }

    foreach ((array) $others as $other) {
        if (!empty($other['open']) && ((int) $other['id'] > (int) $run_id)) {
            return lang('The order was marked as delivered again later, and the run of that delivery writes instead.');
        }
    }

    return '';
}

/**
 * ws_flow_mail_delivery_reason() of a run as things stand now; '' for a run
 * another event started. The review request campaign keeps the same rules
 * (pg_review_request_cancel(), pg_shipment_correction_withdraw()).
 *
 * @param array  $run     ws_flow_runs row
 * @param string $node_id the e-mail box
 * @return string
 */
function ws_flow_mail_delivery_refusal($run, $node_id)
{
    $context = ws_flow_run_context($run);

    if ((string) ($context['event'] ?? '') !== 'order.delivered') {
        return '';
    }

    $order_id = (int) ($context['event_payload']['id'] ?? 0);

    if ($order_id <= 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');

    $others = array();

    foreach ((array) db_items("SELECT id, status, context FROM ws_flow_runs
        WHERE subject_type = '" . e((string) ($run['subject_type'] ?? '')) . "' AND subject_id = '" . (int) ($run['subject_id'] ?? 0) . "'
            AND flow_id = '" . (int) ($run['flow_id'] ?? 0) . "' AND id <> '" . (int) ($run['id'] ?? 0) . "'
        ORDER BY id DESC LIMIT 200") as $row) {
        $about = ws_flow_run_context($row);

        if (((string) ($about['event'] ?? '') === 'order.delivered') && ((int) ($about['event_payload']['id'] ?? 0) === $order_id)) {
            $others[(int) $row['id']] = array('id' => (int) $row['id'], 'open' => in_array((string) $row['status'], array('running', 'waiting'), true), 'sent' => false);
        }
    }

    if (!empty($others)) {
        foreach ((array) db_items("SELECT run_id, result FROM ws_flow_run_steps
            WHERE run_id IN (" . implode(', ', array_keys($others)) . ") AND node_id = '" . e((string) $node_id) . "' AND status = 'done'") as $step) {
            $result = json_decode((string) $step['result'], true);

            if ((int) ($result['data']['sent'] ?? 0) > 0) {
                $others[(int) $step['run_id']]['sent'] = true;
            }
        }
    }

    return ws_flow_mail_delivery_reason(array(
        'status'    => (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'"),
        'returned'  => pg_return_order_fully_refunded($order_id),
        'delivered' => pg_shipment_correction_state_read($order_id)['delivered'],
    ), (int) ($run['id'] ?? 0), $others);
}

/**
 * A marketing e-mail's body with the campaigns' commercial footer at its
 * end: the organization's name and address, then the preferences and
 * unsubscribe link; a few lines of plain text, or a paragraph of HTML. Pure
 * but for the link and the address, given.
 *
 * @param string $body
 * @param string $format       plain_text | html
 * @param string $url          pg_email_preferences_url(), '' for none
 * @param string $organization pg_mail_organization_line(), '' for none
 * @return string
 */
function ws_flow_mail_unsubscribe_footer($body, $format, $url, $organization = '')
{
    $organization = trim((string) $organization);

    if (((string) $url === '') && ($organization === '')) {
        return (string) $body;
    }

    // The reader's line: a member of staff or the job sends it.
    $label = pg_site_lang(function () { return lang('Update email preferences or unsubscribe'); }, true);

    if ($format === 'html') {
        $footer = '<p style="font-size:12px;color:#666">' . (($organization !== '') ? h($organization) . (((string) $url !== '') ? '<br>' : '') : '')
            . (((string) $url !== '') ? h($label) . ': <a href="' . h($url) . '">' . h($url) . '</a>' : '') . '</p>';

        return ws_flow_mail_before_body_end($body, $footer);
    }

    return rtrim((string) $body) . (($organization !== '') ? "\n\n" . $organization : '') . (((string) $url !== '') ? "\n\n" . $label . ":\n" . $url : '');
}
