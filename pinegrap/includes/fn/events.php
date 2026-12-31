<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Announcing something, from wherever it happened.
//
// The event catalogue and the delivery queue live with the API
// (includes/api/outbound/webhooks.php), because that is who sends them. The
// things worth announcing, though, happen all over the software: a contact is
// created by the checkout, by a sign-up form, by a submitted form and by the
// panel's own screen. None of those files should have to know where the API
// keeps its queue, or remember the path to it, so this is the one line they
// call.
//
// Queued, never sent: delivery is the scheduled job's work, so a slow receiver
// cannot hold up a visitor's checkout.
//
// Silent when the API is not installed or its file is missing. An event that
// cannot be queued must never be the reason a sign-up form fails.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The one door every announced moment goes through: the Workspace record, the
// in-process listeners and the webhook queue. $options['listeners'] = false
// records and queues the event without the in-process listeners: the API
// resources, the order paths and the ERP module announce that way. Returns the
// rows queued (one per subscription).
function pg_announce($event, $data = array(), $options = array())
{
    // A Workspace event about a direct message reaches nobody but its two
    // people: no webhook, flow, scheduled action or outside target hears it
    // (includes/workspace/direct.php).
    if (function_exists('ws_direct_event_quiet') && ws_direct_event_quiet($event, (array) $data)) {
        return 0;
    }

    // A bulk import into the Workspace (a Trello board) announces nothing
    // card by card (includes/workspace/task_events.php).
    if (function_exists('ws_events_hushed') && ws_events_hushed($event)) {
        return 0;
    }

    $data = pg_event_order_follow($event, (array) $data);

    // The workspace hears about it first, and whether or not the API is here:
    // a site with no webhooks still wants the new order in its channel.
    // The option kept is what its copy alone says, never a webhook's body.
    pg_event_record($event, (array) ($options['kept'] ?? array()) + (array) $data);

    if (!isset($options['listeners']) || $options['listeners']) {
        pg_announce_listeners($event, $data);
    }

    if (!function_exists('api_webhook_enqueue')) {

        $file = PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php';

        if (!file_exists($file)) {
            return 0;
        }

        require_once($file);
    }

    if (!function_exists('api_webhook_enqueue')) {
        return 0;
    }

    // Recorded above already: the queue must not hold the event twice.
    return (int) api_webhook_enqueue($event, (array) $data, true);
}

// The events of an order itself also say which order it follows, so a listener
// tells a new sale from an exchange or goods sent again.
function pg_event_order_follow($event, array $data)
{
    if (empty($data['id']) || !in_array($event, array('order.created', 'order.status_changed', 'order.shipped', 'order.delivered',
        'order.packed', 'order.pack_short', 'order.cancelled'), true)) {
        return $data;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_fields.php');

    return $data + pg_order_follow_event_fields((int) $data['id']);
}

// What runs in this request when something is announced.
function pg_announce_listeners($event, $data)
{
    // A changed page, product, product group or file makes every page the
    // page cache keeps old once the request ends, whoever made the change
    // (the panel, the API, the MCP server, the workspace).
    if (function_exists('pg_page_cache_announce_dirties') && pg_page_cache_announce_dirties($event)) {
        pg_page_cache_mark_dirty();
    }

    // A product back in stock tells whoever asked to be told.
    if (function_exists('pg_stock_notify_heard')) {
        pg_stock_notify_heard($event, (array) $data);
    }

    // A changed page or record reaches the site's Fediverse followers on the
    // general job's next tick (includes/fn/activitypub_outbox.php). The
    // module is loaded only on a site that has the feature's settings.
    if (preg_match('/^(page|form)\./', (string) $event) && function_exists('pg_config_text') && (pg_config_text('ap_settings') !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
        pg_ap_heard($event);
    }

    // Contacts put into a group get the mail of the campaign profiles that
    // follow the group (includes/fn/mail.php), an address once however many
    // contacts it has.
    if (((string) $event === 'contact_group.members_changed') && function_exists('pg_contact_group_joined_heard')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_group_joined_once.php');
        pg_contact_group_joined_heard($event, pg_contact_group_joins_once($event, (array) $data));
    }

    // A booking done, a ticket checked in, a course completed, a form sent,
    // an order delivered or a mail conversation closed queues the
    // satisfaction surveys that follow it; a cancelled booking or order
    // cancels them (includes/fn/feedback_sends.php).
    if (function_exists('pg_feedback_heard')) {
        pg_feedback_heard($event, (array) $data);
    }

    // Chosen Workspace events to the Slack, Teams and Telegram targets.
    if (function_exists('pg_notify_announced')) {
        pg_notify_announced($event, (array) $data);
    }
}

// The number of an order or a document an event names by its id, as people
// know it; null for none: no record behind the id, a cart, a draft. Pure.
function pg_event_number($number)
{
    $number = (string) $number;

    return (($number === '') || ($number === '0')) ? null : $number;
}

// What customer.consent_changed carries for a consent_log row, or null when
// the row announces nothing: a cookie answer (no customer), a pending one (no
// answer yet), an import (a bulk path), an erasure (the customer is gone), the upgrade, or
// no customer record to name.
function pg_consent_changed_event($id, $row, $contact_id)
{
    if (($row['channel'] === 'cookie') || ($row['status'] === 'pending') || in_array($row['source'], array('import', 'erasure', 'upgrade'), true) || ((int) $contact_id <= 0)) {
        return null;
    }

    return array(
        'id'      => (int) $contact_id,
        'consent' => array(
            'id'         => (int) $id,
            'channel'    => (string) $row['channel'],
            'purpose'    => (string) $row['purpose'],
            'status'     => (string) $row['status'],
            'source'     => (string) $row['source'],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['created_at']),
        ),
    );
}

// A consent answer just written to consent_log (pg_consent_log_record()). A
// row kept under the account alone names the account's customer record.
function pg_announce_consent_changed($id, $row)
{
    $contact_id = (int) $row['contact_id'];

    if (($contact_id <= 0) && ((int) $row['user_id'] > 0)) {
        $contact_id = (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $row['user_id'] . "'");
    }

    $event = pg_consent_changed_event($id, $row, $contact_id);

    if ($event !== null) {
        pg_announce('customer.consent_changed', $event);
    }
}

// The campaign.sent payload; no database. Identifiers only: the figures are
// read from GET /campaigns/{id} or GET /campaigns/sms.
function pg_campaign_sent_event($channel, $id, $type)
{
    return array(
        'id'      => (int) $id,
        'channel' => ($channel === 'sms') ? 'sms' : 'email',
        'type'    => ($type === 'automatic') ? 'automatic' : 'manual',
    );
}

// The whatsapp.received payload of a customer's message the webhook kept
// (includes/fn/whatsapp_webhook.php); no database. Single values only, as a
// flow's start box reads them: id (the whatsapp_inbox row), from (E.164
// digits, '' for a user known only by username), profile_name, type (text,
// image, button and Meta's others), body (the text, a caption or a button's
// title, cut to 1000 characters) and contact_id (0 for a number no contact
// has, or several with nothing to say which of them wrote). Never the media
// or the wamid.
function pg_whatsapp_received_event($inbox_id, $message, $contact_id)
{
    $message = is_array($message) ? $message : array();
    $text = function ($key) use ($message) {
        return (isset($message[$key]) && is_scalar($message[$key])) ? trim((string) $message[$key]) : '';
    };

    return array(
        'id'           => (int) $inbox_id,
        'from'         => preg_replace('/\D+/', '', $text('from')),
        'profile_name' => mb_substr($text('profile_name'), 0, 200, 'UTF-8'),
        'type'         => mb_substr($text('type'), 0, 24, 'UTF-8'),
        'body'         => mb_substr($text('body'), 0, 1000, 'UTF-8'),
        'contact_id'   => max(0, (int) $contact_id),
    );
}

// A contact that did not exist a moment ago, whichever screen or form made it.
//
// The address book is written from eight places in this software and most of
// them insert an empty row first and fill it in a moment later, so the caller
// rarely has the e-mail address to hand at the point it knows the id. Rather
// than make every caller carry one, this reads it back - one indexed lookup,
// and only when a contact was really created.
//
// Bulk paths do not call this: an import of five thousand rows would put five
// thousand events in the queue and the receiver would learn nothing it could
// not have read in one listing. The event catalogue says so.
//
// $address_held: a site form made it for an address over its limit for the
// day, so no flow writes to it (ws_flow_address_held_line()).
function pg_announce_contact_created($contact_id, $email = null, $address_held = false)
{
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return;
    }

    if (($email === null) && (function_exists('db'))) {
        $email = db("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1");
    }

    pg_announce('customer.created', array(
        'id'    => $contact_id,
        'email' => (string) $email,
    ) + ($address_held ? array('address_held' => true) : array()));
}

// What contact_group.members_changed carries: the group, and the contacts put
// into it and taken out of it as two lists of ids. null when nobody moved, so a
// save that ticked what was already ticked announces nothing.
function pg_contact_group_members_event($contact_group_id, $name, $added, $removed)
{
    $lists = array('added' => array(), 'removed' => array());

    // Repeats are found through a keyed set: a recompute pass hands over
    // every contact it added at once, and a search of the list for each id
    // grew with the square of the pass.
    foreach (array('added' => $added, 'removed' => $removed) as $key => $ids) {
        $seen = array();

        foreach ((array) $ids as $id) {
            $id = (int) $id;

            if (($id > 0) && !isset($seen[$id])) {
                $seen[$id] = true;
                $lists[$key][] = $id;
            }
        }
    }

    if (((int) $contact_group_id <= 0) || (empty($lists['added']) && empty($lists['removed']))) {
        return null;
    }

    return array(
        'id'      => (int) $contact_group_id,
        'name'    => (string) $name,
        'added'   => $lists['added'],
        'removed' => $lists['removed'],
    );
}

// Contacts put into or taken out of one contact group: one event for the
// change, not one per contact, so ticking a group for two hundred selected
// contacts queues one row per subscriber. The group's name is read back when
// the caller does not have it; a group that is not there is not announced.
// A flow's contact group box gives its flow's id, so the joins it caused do
// not start that flow again.
function pg_announce_contact_group_members($contact_group_id, $added = array(), $removed = array(), $name = null, $flow_id = 0)
{
    $contact_group_id = (int) $contact_group_id;

    if (!pg_contact_group_members_event($contact_group_id, '', $added, $removed)) {
        return;
    }

    if ($name === null) {
        $name = db_value("SELECT name FROM contact_groups WHERE id = '" . $contact_group_id . "' LIMIT 1");

        if ($name === null) {
            return;
        }
    }

    $event = pg_contact_group_members_event($contact_group_id, $name, $added, $removed);

    pg_announce('contact_group.members_changed', $event);

    // Flows hear each contact who joined on their own (contact_group.joined):
    // a run is about one contact, so a change of two hundred keeps two
    // hundred rows, worked off by the workspace's event run. The webhooks
    // keep the one members_changed event above.
    foreach (pg_contact_group_joined_events($event, $flow_id) as $joined) {
        pg_event_record('contact_group.joined', $joined);
    }
}

// What contact_group.joined carries for each contact a members_changed event
// put into the group: the contact (id, as every contact event names it, and
// contact_id for a flow's {{trigger.contact_id}}), the group and its name.
// A flow's contact group box that made the change names its flow in _flow,
// so that flow does not start again on its own add (ws_events_start());
// the workspace's event run takes it out before a run reads the payload.
// Nobody added, or no event, gives an empty list.
function pg_contact_group_joined_events($event, $flow_id = 0)
{
    $out = array();

    if (!is_array($event) || ((int) ($event['id'] ?? 0) <= 0)) {
        return $out;
    }

    foreach ((array) ($event['added'] ?? array()) as $contact_id) {
        $out[] = array(
            'id'         => (int) $contact_id,
            'contact_id' => (int) $contact_id,
            'group_id'   => (int) $event['id'],
            'group_name' => (string) ($event['name'] ?? ''),
        ) + (((int) $flow_id > 0) ? array('_flow' => (int) $flow_id) : array());
    }

    return $out;
}

// The events the workspace listens to (includes/workspace/watch.php): what
// starts a scheduled action with an event rule, and what is written into the
// channels that watch a record. Only these are kept from pg_announce() and
// erp_event(): of the ERP's (erp.*) only the ones a flow may start on, and the workspace keeps its
// own (workspace.*) through ws_event(), only while a scheduled action waits
// for one - a public channel announces every message.
function pg_event_workspace_events()
{
    return array(
        'order.created',
        'order.status_changed',
        'order.shipped',
        'order.delivered',
        'order.cancelled',
        'order.packed',
        'order.pack_short',
        'order.return.requested',
        'stock.low',
        'customer.created',
        'customer.updated',
        'contact_group.joined',
        'product.updated',
        'form.submitted',
        'booking.created',
        'booking.confirmed',
        'booking.rescheduled',
        'booking.cancelled',
        'booking.completed',
        'queue.joined',
        'queue.called',
        'queue.served',
        'queue.no_show',
        'product.review.created',
        'order.return.approved',
        'order.return.received',
        'order.return.refunded',
        'order.withdrawal.received',
        'order.withdrawal.handled',
        'order.withdrawal.refused',
        'order.proof.sent',
        'order.proof.approved',
        'order.proof.changes_requested',
        'order.abandoned',
        'order.review_due',
        'order.product_ordered',
        'cart_quote.created',
        'cart_quote.ordered',
        'marketplace.order.imported',
        'shipment.problem',
        'shipment.problem_resolved',
        'customer.rhythm_stage_changed',
        'customer.reorder_due',
        'customer.hot',
        'customer.returned',
        'affiliate.applied',
        'affiliate.approved',
        'subscription.failed',
        'subscription.renewed',
        'subscription.cancelled',
        'subscription.skipped',
        'subscription.price_changed',
        'subscription.updated',
        'form.paid',
        'application.scored',
        'application.decided',
        'inventory.changed',
        'user.created',
        'customer.consent_changed',
        'mail.bounced',
        'whatsapp.received',
        'campaign.sent',
        'page.created',
        'page.updated',
        'content.review_due',
        'prototype.approved',
        'prototype.changes_requested',
        'prototype.commented',
        'calendar_event.reserved',
        'credit.issued',
        'credit.expired',
        'credit.expiring',
        'access.ending',
        'referral.rewarded',
        'course.completed',
        'ticket.checked_in',
        'calendar_event.reservation_moved',
        'calendar_event.reservation_reduced',
        'calendar_day.closed',
        'feedback.received',
        'feedback.detractor',
        'volunteer.applied',
        'volunteer.approved',
        'shift.signed_up',
        'shift.unfilled',
        'volunteer.checked_in',
        'volunteer.hours_approved',
        'erp.invoice.created',
        'erp.invoice.paid',
        'erp.invoice.overdue',
        'erp.invoice.edoc_changed',
        'erp.receipt.created',
        'erp.edoc.received',
        'erp.quote.accepted',
        'erp.quote.rejected',
        'erp.quote.change_requested',
    );
}

// The payload as the workspace keeps it: what a flow's start box reads must
// be a single value (ws_flow_event_outputs()), so a consent's nested answer
// is laid out flat, a bounce's yes/no becomes 0/1 and a bounce names the
// contact of its address ($contact_of: address => contact id, 0 for none).
// A shipment names whose parcel it is, as the shipping e-mail does
// ($names_of: ship_tos ids => names, '' for an order with one address), and
// what of the order is still to come ($waits_of: ship_tos ids => text).
// The webhook's own body is left as it is: it names no person of a shipment.
// Pure but for $contact_of, $names_of and $waits_of.
function pg_event_workspace_payload($event, $payload, $contact_of = 'pg_contact_of_address', $names_of = 'pg_shipment_recipient_names', $waits_of = 'pg_shipment_still_to_come')
{
    $payload = (array) $payload;

    if ((string) $event === 'customer.consent_changed') {
        $consent = is_array($payload['consent'] ?? null) ? $payload['consent'] : array();

        foreach (array('channel', 'purpose', 'status', 'source') as $key) {
            $payload['consent_' . $key] = (string) ($consent[$key] ?? '');
        }
    }

    // An invoice's e-document: its status as a single value.
    if ((strpos((string) $event, 'erp.invoice.') === 0) && is_array($payload['edoc'] ?? null)) {
        $payload['edoc_status'] = (string) ($payload['edoc']['status'] ?? '');
    }

    if ((string) $event === 'mail.bounced') {
        $payload['suppressed'] = empty($payload['suppressed']) ? 0 : 1;
        $payload['contact_id'] = (int) call_user_func($contact_of, (string) ($payload['address'] ?? ''));
    }

    if (in_array((string) $event, array('order.shipped', 'order.delivered'), true)) {
        $payload['recipient_names'] = (string) call_user_func($names_of, array((int) ($payload['ship_to_id'] ?? 0)));
        $payload['still_to_come'] = (string) call_user_func($waits_of, array((int) ($payload['ship_to_id'] ?? 0)));
    }

    return $payload;
}

// The site's events kept only while an active scheduled action or flow
// names them: a stock change comes with every line of every sale, and the
// customer rhythm pass may announce thousands of customers in one night, and
// a busy walk-in queue makes four events of each of hundreds of numbers a
// day; rows nobody waits for would hold up the run's batch for the events
// people do. So are the e-mails' own events (pg_event_mail_starts()): a pass
// tells many people at once.
function pg_event_workspace_on_demand()
{
    return array_merge(
        array('inventory.changed', 'customer.rhythm_stage_changed', 'customer.reorder_due', 'queue.joined', 'queue.called', 'queue.served', 'queue.no_show'),
        pg_event_mail_starts()
    );
}

// The events that only start flows, each the moment an automatic e-mail of
// the shop is due: recorded with pg_event_record() alone, never announced to
// a webhook or listed by the API. Their payload holds ids and plain facts,
// never a link or a text made for the customer, and _key, which names the
// record so that it starts a flow once however often it is told
// (ws_flow_event_own_key()). A flow's starts over the hourly limit wait in
// their order (ws_starts_event_waits()). Pure.
function pg_event_mail_starts()
{
    return array(
        'order.abandoned',
        'order.review_due',
        'order.product_ordered',
        'credit.expiring',
        'access.ending',
        'subscription.price_changed',
        'subscription.updated',
    );
}

// Is the event kept, given the rules of the active scheduled actions that
// may name it? Every event but the on-demand ones is; an on-demand one only
// when an event rule names it. Pure.
function pg_event_workspace_awaited($event, $rules_rows)
{
    if (!in_array((string) $event, pg_event_workspace_on_demand(), true)) {
        return true;
    }

    return pg_event_rules_name($event, $rules_rows);
}

// Is the event kept on a site with the Workspace on or off? On, as
// pg_event_workspace_awaited() says: its channels hear about the records
// they watch. Off, only a flow's start box hears a site event, so every
// event is kept the way an on-demand one is: while an event rule of a live
// flow names it ($rules_rows read for flows only). Pure.
function pg_event_workspace_kept($event, $workspace_on, $rules_rows)
{
    return $workspace_on ? pg_event_workspace_awaited($event, $rules_rows) : pg_event_rules_name($event, $rules_rows);
}

// How many days before the last day a start on access.ending is told of: 7
// where its box says none, 1 to 90.
define('PG_EVENT_DAYS_BEFORE', 7);
define('PG_EVENT_DAYS_BEFORE_MAX', 90);

// The days_before of a start box's settings or of its rule, null for none, as
// a whole number within the limits; an emptied field or a word is 1. Pure.
function pg_event_days_before($days)
{
    if ($days === null) {
        return PG_EVENT_DAYS_BEFORE;
    }

    return (is_bool($days) || !is_numeric($days)) ? 1 : (int) max(1, min(PG_EVENT_DAYS_BEFORE_MAX, (float) $days));
}

// Does one of the rules name this event in an event rule? $rules_rows are
// ws_scheduled_actions.rules, JSON lists of rules. Pure.
function pg_event_rules_name($event, $rules_rows)
{
    foreach ((array) $rules_rows as $rules) {
        foreach ((array) json_decode((string) $rules, true) as $rule) {
            if (is_array($rule) && (($rule['type'] ?? '') === 'event') && ((string) ($rule['event'] ?? '') === (string) $event)) {
                return true;
            }
        }
    }

    return false;
}

// The rules of the active scheduled actions that may name an event, read
// once a request for each event: an on-demand event's, or any event's on a
// site whose Workspace is off, where only the anchors of flows (flow_id > 0)
// run ($flows_only).
function pg_event_workspace_waiting_rules($event, $flows_only = false)
{
    static $read = array();

    $event = (string) $event;
    $key = ($flows_only ? 'flows:' : 'all:') . $event;

    if (!isset($read[$key])) {
        $read[$key] = (pg_schema_has('ws_scheduled_actions') && (!$flows_only || pg_schema_has('ws_scheduled_actions', 'flow_id')))
            ? array_column((array) db_items("SELECT rules FROM ws_scheduled_actions WHERE status = 'active'" . ($flows_only ? ' AND flow_id > 0' : '') . " AND rules LIKE '%" . e($event) . "%' LIMIT 50"), 'rules')
            : array();
    }

    return $read[$key];
}

// Keeps an event for the workspace and its flows to pick up (ws_events_in).
//
// One INSERT and nothing else: the visitor's checkout or form submission is
// still waiting, so nothing here reads a channel or runs an action. The
// workspace's own run (ws_events_process(), started by an open screen or by
// the general job) works the rows off later. The workspace's files are not
// loaded for this; front pages never load them.
//
// Automation flows run whether or not the Workspace is switched on
// (pg_flows_enabled()). With it off only a flow's start box hears an event,
// so the event is kept only while a live flow waits for it: one read of the
// waiting rules, once a request for each event.
//
// Silent when neither the Workspace nor flows run, when the event is not one
// they listen to, and when the table is not there yet (2026.4.8, 8.85).
function pg_event_record($event, $payload = array())
{
    $workspace = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    if (!$workspace && !(function_exists('pg_flows_enabled') && pg_flows_enabled())) {
        return;
    }

    if (!in_array((string) $event, pg_event_workspace_events(), true)) {
        return;
    }

    if (!function_exists('pg_schema_has') || !pg_schema_has('ws_events_in')) {
        return;
    }

    $ask = !$workspace || in_array((string) $event, pg_event_workspace_on_demand(), true);

    if ($ask && !pg_event_workspace_kept($event, $workspace, pg_event_workspace_waiting_rules($event, !$workspace))) {
        return;
    }

    $payload = pg_event_workspace_payload($event, (array) $payload);
    $json = json_encode(pg_event_payload_depth((array) $payload), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

    db("INSERT INTO ws_events_in (event, payload, created_at, taken_at)
        VALUES ('" . e((string) $event) . "', '" . e(($json === false) ? '{}' : $json) . "', UNIX_TIMESTAMP(), 0)");
}

// The payload with the chain depth an event caused right now stands at
// (ws_event_depth()), as ws_event() stamps it: an order a flow's step makes
// starts the actions waiting for it one step further down the run's chain,
// so a loop of runs stops at the chain limit (ws_events_start()). Outside a
// run, or where the workspace's files are not loaded, it is left as it is.
function pg_event_payload_depth($payload)
{
    $payload = (array) $payload;
    $depth = function_exists('ws_event_depth') ? (int) ws_event_depth() : 0;

    if ($depth > 0) {
        $payload['_depth'] = $depth;
    }

    return $payload;
}
