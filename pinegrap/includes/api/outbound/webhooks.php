<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Telling an outside system that something happened here.
//
// Without this an integration has to ask "anything new?" on a timer, and the
// interval is a straight trade between how stale an order may be and how much
// pointless traffic the site carries. A webhook turns that into one call at the
// moment it matters.
//
// Nothing is delivered inside the request that caused it. An order that has just
// been paid for must not wait on somebody else's server - if their endpoint is
// slow, the customer watches a spinner; if it hangs, the checkout hangs. The
// event goes into a queue and the cron sends it.

if (!defined('PG_INIT_LOADED')) {
	exit;
}

require_once(dirname(__FILE__) . '/http.php');
require_once(dirname(__FILE__) . '/../app_access.php');
require_once(dirname(__FILE__) . '/webhook_permissions.php');

// The events an application may subscribe to. A name that is not in here cannot
// be stored, so a subscription always means something.
function api_webhook_events() {

	// A module announces its own events from its own file. The core list wins a
	// name it already uses, so a module cannot quietly redefine order.created.
	require_once(dirname(__FILE__) . '/../modules.php');

	return api_webhook_core_events() + api_module_contributions('webhook_events');

}

// The core's own events, without the modules'. What each carries in data is
// beside it in api_webhook_event_payloads() (webhook_payloads.php).
function api_webhook_core_events() {

	return array(
		// What no event tells stands at the line a receiver starts from, with
		// the read that finds it.
		'order.created'        => 'A new order was placed. No order event tells of a payment recorded later or taken back: GET /orders with modified_since lists the order each time. Money given back is told by order.refunded',
		'order.status_changed' => 'An order moved to another status, or a cancelled one was restored (not an export of the orders list or a download by ShipWorks, which mark many orders at once as exported; those orders are listed by GET /orders?modified_since=)',
		'order.shipped'        => 'A tracking number was recorded for an order',
		'order.delivered'      => 'The last goods of an order arrived at an address',
		'order.cancelled'      => 'An order was cancelled',
		// A booking on orders.refunded_amount (includes/fn/order_refund_event.php).
		'order.refunded'       => 'Money given back on an order was booked, or came back to the shop later (amount below 0): by amount or by line, through a return, as store credit, or a refund without a clear answer once it is known to be paid. The amounts add up to refunded_amount of GET /orders/{id}, so follow the money by this event alone. Not sent for what is not in refunded_amount: a payment a cancellation gives back whole (order.cancelled says refunded), a cancelled order marked as refunded by hand, and the part gift cards or store credit paid',
		// A parcel checked on the Pack screen (includes/fn/pack.php): every
		// unit of the address scanned into the box. id is the order's; the
		// address, its wave, the packer and the units follow, never the
		// customer.
		'order.packed'         => 'A parcel of an order\'s address was checked into its box on the Pack screen, once for each parcel; ships_later counts the units that were not in the shop yet and go in another one (a pack closed short is not announced as packed)',
		// The same data when the packer closes the pack short: missing
		// lists the units not scanned by product.
		'order.pack_short'     => 'An order\'s address was closed on the Pack screen with units missing; it waits until the pack is finished',
		// A customer return (includes/fn/returns.php). id is the order's, as
		// in every order.* event; return_id, status, source, reason and the
		// lines follow. Announced from the return model, so every path that
		// makes the move announces it: a request from My Account, the panel or
		// the API, an approval on one return's screen or a bulk approval (one
		// event per request it approves - a person ticks each one, it is not
		// an import), the goods marked received, and the refund once its
		// outcome stands.
		// A rejection, the parcel sent back, a withdrawn request and a closing
		// are not announced; the descriptions say so.
		'order.return.requested' => 'A return was requested for an order: by the customer in My Account, recorded by staff on the panel, or recorded through the API (a withdrawn request is not announced)',
		'order.return.approved'  => 'A return request was approved, one event per request a bulk approval takes (a rejection is not announced)',
		'order.return.received'  => 'The goods of a return arrived back at the shop (the customer saying the parcel left is not announced)',
		'order.return.refunded'  => 'A received return, or one approved without the goods, was refunded through the payment service, recorded as refunded another way, or given as store credit (refund_method credit). A refund the service gave no clear answer to is announced once it is known to be paid, so unclear is always false (closing a return is not announced). Follow the money of the order by order.refunded alone, which is sent for this refund too: do not add the two',
		// A buyer's statement of withdrawal (includes/fn/withdrawal_staff.php).
		// id is the order's. Announced by the model, so from the public page,
		// the panel, the API and a cancelled order alike; the same statement
		// sent twice is one, and who made it is never in the payload.
		'order.withdrawal.received' => 'A buyer withdrew from the contract of an order: on the page of the shop, or recorded through the API',
		'order.withdrawal.handled'  => 'A statement of withdrawal was answered: a return took its goods, the order was cancelled, or staff marked it handled',
		'order.withdrawal.refused'  => 'A statement of withdrawal was refused',
		// A proof of an order line (includes/fn/order_proofs.php). id is the
		// order's. Announced by the model as a version is sent or answered,
		// so from View Order, the buyer's page and the API alike; a reminder
		// and a version replaced by the next one are not.
		'order.proof.sent'       => 'A version of an order line\'s proof was sent to the buyer, by staff or through the API (a reminder is not announced)',
		'order.proof.approved'   => 'The newest version of a proof was approved: by the buyer, or by staff for them (answered_by says which)',
		'order.proof.changes_requested' => 'The buyer asked for changes to a proof; the shop sends the next version',
		// A marketplace package (includes/api/outbound/orders.php, sync.php).
		// id is the order's, as in every order.* event; the account, the
		// provider and the marketplace's own order and package ids follow.
		// Each is announced where it happens here, not when a later pull
		// sees it again: an order written for a package, a cancellation the
		// order took now, a shipment the shop reported with its own carrier.
		'marketplace.order.imported'  => 'A marketplace package was imported as an order, one event per package (a package cancelled before its first import writes no order and is not announced)',
		'marketplace.order.cancelled' => 'A marketplace cancelled an imported order and the order was cancelled here; order.cancelled is sent as well (not for one that had already shipped)',
		'marketplace.order.shipped'   => 'An order the shop ships with its own carrier was reported shipped to the marketplace, with its tracking link (a parcel of the marketplace\'s own carrier arrives as order.shipped)',
		// A delivery problem on a parcel (includes/fn/delivery_tower_tell.php),
		// from the hourly problem pass. id is the order's, as in every
		// order.* event; the parcel, its carrier, the kind and the province
		// follow, never the street address.
		'shipment.problem'          => 'The hourly check found a delivery problem on a parcel: stuck in transit longer than its carrier usually takes, not handed over to the carrier, a delivery problem reported by the carrier, or returned; once per parcel and kind while it stays open (the problems already there when the check first ran on a site are not announced). order_type marketplace means the shop must not write to that buyer',
		'shipment.problem_resolved' => 'A later parcel status settled a delivery problem: the parcel was delivered, scanned by the carrier, or its status moved on (a problem closed by staff, or closed because its order was cancelled or its parcel removed, is not announced)',
		// A cart quote (includes/fn/cart_quotes.php): products and quantities
		// sent to a customer as a link. id is the quote's; status, state,
		// contact_id, order_id, valid_until and the items (product_id,
		// quantity) follow, never the link. Announced from the cart quote
		// functions, so the screens, the API, the link page and the order's
		// completion alike. A new link and a quote running past its last day
		// are not announced (nothing marks it expired).
		'cart_quote.created'   => 'A cart quote was made, on the cart quotes screen or through the API',
		'cart_quote.applied'   => 'A cart quote\'s link put its products into a visitor\'s cart; added says how many lines went in (the same cart again is not announced)',
		'cart_quote.ordered'   => 'The cart a cart quote\'s link filled was ordered, from the checkout or a payment service\'s message; order_number names the order',
		'cart_quote.cancelled' => 'A cart quote was cancelled, on the cart quotes screen or through the API (one that runs past its last day is not announced)',
		// A store-run subscription (includes/fn/subscription_renewal.php,
		// pg_subscription_announce()). id is the subscription's; customer_id,
		// product_id, status, previous_status, kind (the history event),
		// order_id (the renewal order), amount, currency, payment_service, next_charge_at,
		// retry_count, product_name, order_number (the renewal order's),
		// new_amount, new_amount_date and new_amount_reason (a price change told
		// but not charged yet) follow, never the card or its links. next_charge_at is null for a
		// subscription cancelled with a payment due (it ends at the renewal
		// job's next run) or while a renewal payment is being settled; a paused
		// one keeps its date, and a resume after it moves to the next of the
		// series (pg_subscription_transition_fields()). Announced once per written
		// event, whoever made the move: the renewal job, a payment service's
		// message, the customer in My Account, staff on the panel or the API.
		// A bounce or a spam complaint recorded for an address
		// (includes/fn/mail_bounces.php, pg_mail_bounce_record()). address,
		// kind (hard, soft, complaint), source, suppressed (whether mail to
		// the address is now stopped), message_id and campaign_id. A manual
		// block from the panel is not announced.
		'mail.bounced'     => 'A message to an address bounced; suppressed says whether mail to it is now stopped',
		// A customer's message to the site's WhatsApp number, as the webhook
		// receiver kept it (pg_whatsapp_received_event()): id, from, profile_name,
		// type, body and contact_id; never the media.
		'whatsapp.received' => 'A customer wrote to the site\'s WhatsApp number; contact_id names the contact of the number, 0 for none',
		'mail.complained'  => 'A recipient marked a message as spam: mail to the address is stopped and its e-mail marketing consent withdrawn',
		// A booking (includes/fn/booking_messages.php, pg_booking_changed()).
		// id is the booking's; service_id, staff_id, user_id, name, email,
		// start_at, end_at (UTC), status, source, service_name and
		// staff_name follow, and on booking.rescheduled previous_start_at,
		// previous_staff_id and previous_staff_name, never the manage link. A
		// visitor's hold is not announced, nor a reminder.
		'booking.created'     => 'A booking was made: a request, or a booking confirmed at once (booking.confirmed follows then); a visitor\'s hold of a slot is not announced',
		'booking.confirmed'   => 'A booking was confirmed, at once or after it was requested',
		'booking.rescheduled' => 'A booking was moved to another time, handed to another staff member, or both; start_at, end_at and staff_id are the new ones, previous_start_at and previous_staff_id where it stood before (the one that is the same did not change)',
		'booking.cancelled'   => 'A booking was cancelled, by the customer or by staff',
		'booking.completed'   => 'Staff marked a booking done, on the agenda or through the API',
		// A walk-in queue number (includes/fn/walk_in_queue_tickets.php,
		// pg_waiting_event_payload()). id is the number's; place, service,
		// number (A-012), state, the desk and its staff member, the person's
		// name, phone and e-mail and the times (UTC) follow, never the link.
		'queue.joined'  => 'A walk-in queue number was taken: on the public page, at the kiosk, by staff or through the API',
		'queue.called'  => 'A walk-in queue number was called to a desk with Call next, on the desk screen or through the API (Call again is not announced)',
		'queue.served'  => 'A walk-in queue number was finished at its desk',
		'queue.no_show' => 'A called walk-in queue number was marked Not here and left the queue (one moved back to wait again is not announced)',
		'subscription.renewed'   => 'A subscription was charged for its next period; order_id names the renewal order',
		'subscription.failed'    => 'A subscription\'s renewal was refused or waits for the customer to confirm the payment; status ended when the last retry failed (the end itself is not announced again)',
		'subscription.cancelled' => 'A subscription was cancelled and is not charged again; it runs until next_charge_at, which is null when a payment was due or being settled (its end is not announced)',
		'subscription.paused'    => 'A subscription was paused: nothing is charged until it is resumed',
		'subscription.resumed'   => 'A paused subscription was resumed and is charged again from next_charge_at',
		'subscription.skipped'   => 'The next delivery of a subscription was skipped: nothing is charged or sent on skipped_date, the next charge is on next_charge_at',
		'subscription.skip_taken_back' => 'A skipped delivery is made after all: skipped_date, the day that was left out, is charged again, on next_charge_at',
		// A customer's store credit (includes/fn/store_credit_events.php): id is
		// the card's (GET /gift-cards/{id}); account_id, customer_id, kind,
		// reason, amount, balance, expires_at, source (the kind's name) and
		// name (the customer's) follow, never the code.
		'credit.issued'  => 'Store credit was given to a customer: reward points converted, a refund paid as credit, a referral\'s reward, or issued by staff on the customer\'s screen or through the API; GET /customers/{id}/credit lists the cards',
		'credit.used'    => 'An order spent a customer\'s store credit card; order_id and amount_used name the order and what it took, balance what is left (giving it back when the order is cancelled is not announced)',
		'credit.expired' => 'A store credit card reached its end with money left and was closed by the scheduled job; expired_amount is what was left (a card voided by staff, through the API or by an erasure is not announced)',
		// An affiliate commission's status (includes/fn/commission_list.php,
		// pg_commission_status_save()): id is the commission's; reference_code,
		// status, previous_status, affiliate_code, order_id and amount follow.
		// Announced where a person or an application moves it; an order's
		// cancellation voiding its commissions, and a restore giving them
		// back, are not (order.cancelled is), nor is a new commission.
		// A referral's reward (includes/fn/referral.php,
		// pg_referral_order_completed()): id is the referral's commission row;
		// reference_code, affiliate_code (the referral code), order_id (the
		// friend's order), amount, customer_id and account_id (the referrer)
		// and card_id (the store credit card) follow. Once per reward, after
		// the order's completion; a restore giving it again is credit.issued.
		'referral.rewarded' => 'A friend\'s completed order earned its referrer the referral reward as store credit (once per reward: a reward taken back by a cancel or a refund, and one given again when the order is restored, are not announced; credit.issued is)',
		'commission.status_changed' => 'A commission was moved to another status on the commissions screen or through the API (not the voiding by an order\'s cancellation or its restore; a new commission is not announced)',
		// An application or an approval for the affiliate program
		// (includes/fn/contacts.php): id is the contact's; affiliate_code and
		// affiliate_name follow. A send of the sign-up form gives one of the
		// two at most (pg_affiliate_sign_up_event()).
		'affiliate.applied'         => 'An application for the affiliate program was sent on the sign-up form, or a waiting one was changed, and it waits for approval (not one the program approves by itself, which is affiliate.approved, nor one sent again unchanged)',
		'affiliate.approved'        => 'A contact was approved as an affiliate: from the approval link, on the contact form (a contact created there as approved too), through the API, by an import that updates the contact, or by the sign-up form\'s automatic approval (not a contact an import creates already approved)',
		'product.created'      => 'A new product was added',
		'product.updated'      => 'A product was changed',
		// Moving a product to the Recycle Bin through the API announces this
		// too, with recycled: true in the data: the product leaves the listing
		// either way, and a receiver that only heard of outright deletions
		// would keep selling one the shop no longer offers.
		'product.deleted'      => 'A product was deleted, or moved to the Recycle Bin (recycled: true)',
		// A review of a product or of a group of options, as the visitor sends
		// it from the page: published at once or held for moderation (status).
		// Publishing it later, the store's reply and a removal are not
		// announced; GET /products/{id}/reviews lists them.
		'product.review.created' => 'A review of a product was written on its page (published or held for moderation; a later publication or the store\'s reply is not announced)',
		// Every stock writer on the site announces it: the checkout and a
		// local sale, the product screen and its list, a barcode scan, the
		// bulk edit of selected products (pg_product_stock_changed()), as the
		// stock API, the Workspace and an ERP document do. What stays quiet is
		// the bulk paths, for the reason the contact import does: the product
		// import, a marketplace order import and an ERP stock count (a
		// cancel's put-back announces each product, pg_order_stock_put_back()). They still move products.timestamp, so GET
		// /products?updated_since= lists the product. The description says so.
		// On a site with stock locations the payload adds location_id,
		// location_name and location_quantity (pg_stock_event_location_fields());
		// quantity stays the total. A transfer between locations leaves the
		// total as it was and is not announced (GET /inventory reads it),
		// unless one of the two is closed to sale.
		'inventory.changed'    => 'A product stock level changed: a sale, a scan, a screen, the API, the Workspace or an ERP document (not product imports, marketplace order imports or a stock count; those products are listed by GET /products?updated_since=). quantity is the total; on a site with stock locations location_id, location_name and location_quantity name the location that changed. Units at a location closed to sale are not in quantity. A transfer between locations is announced only when one of the two is closed to sale: otherwise the total stays the same',
		// The line is pg_product_stock_low_line(): without a minimum and
		// without a threshold there is no low to cross.
		'stock.low'            => 'A product fell to or below its low-stock line: its own minimum in the ERP, or the shop\'s low-stock threshold for a product without one',
		// The address book is written from eight places - the checkout, express
		// checkout, the custom forms, the affiliate sign-up, the e-mail
		// preferences screen, a Google sign-in, the panel's contact screen and
		// this API - and every one of them announces the contact it made. What
		// stays quiet is the bulk paths: a contact import or a campaign upload
		// would put thousands of events on the queue, and a receiver learns more
		// from one listing than from the flood. The description says so, because
		// a subscription that silently misses a case is worse than one that is
		// honest about its edge.
		'customer.created'     => 'A customer record was created (not bulk imports)',
		'customer.updated'     => 'A customer record was changed through the API',
		'customer.deleted'     => 'A customer record was deleted through the API. No event tells of one deleted or merged into another on the panel, or erased by a personal data request, and GET /changes/deleted does not list it: GET /customers/{id} then answers 404, and the record is missing when GET /customers is read whole',
		// Panel accounts opened, changed or closed by an application; the
		// panel's own user screens do not announce.
		'user.created'         => 'A panel user account was created through the API',
		'user.updated'         => 'A panel user account was changed through the API',
		'user.deleted'         => 'A panel user account was deleted through the API',
		// Every row of the consent log a person gave (sign-up, account and
		// unsubscribe pages, checkout, custom forms), staff or an application
		// set, or İYS sent back; a cookie answer and an erasure name no
		// customer, an import is a bulk path.
		'customer.consent_changed' => 'A customer gave or withdrew a consent: on a sign-up, account or unsubscribe page, at checkout, on a form, or as a refusal pulled back from İYS; or staff or an application set it for them (consent.source is panel or api) (not imports, erasures or cookie answers); GET /customers/{id}/consents lists them',
		// Customer rhythm (includes/fn/customer_rhythm_tell.php), from the
		// nightly pass on a site with the shop: id is the customer's contact;
		// the stage, the one before, the own interval, the days since the last
		// order, the chance, the expected 12 months and the last order follow,
		// never a name or an address. A customer without a contact, or with
		// only marketplace orders, is never announced.
		'customer.rhythm_stage_changed' => 'The nightly customer rhythm pass moved a customer to another stage: regular, due, late, slipping (slipping away), lost or won_back. Between two orders a stage only moves forward, once per stage; a rebuild that only changes the store\'s figures, and a customer\'s first stage, are not announced. Only for a customer with a contact, never a marketplace buyer',
		// The visitor journey's interest score (includes/fn/lead_tell.php),
		// from the scoring pass: id is the contact; the scores, the reason
		// codes and the interests follow, never the pages seen. Contacts with
		// a panel role are never scored.
		'customer.hot'         => 'A contact\'s interest score reached the site\'s hot threshold (60 unless changed under Site Settings, Visitors and privacy); again only after it fell below and rose. Only contacts whose visits are tied with the marketing cookie yes, never a panel user',
		'customer.returned'    => 'A hot contact started a new visit; at most once a day a contact. Only contacts whose visits are tied with the marketing cookie yes, never a panel user',
		'customer.reorder_due' => 'Products a customer buys again are due by their own rhythm: each product named once per purchase, from 3 days before its due day until 7 days after it, and at most one event per customer in 7 days (these days are the shop\'s settings). Not for a product bought again since, off sale or out of stock; with the comparison share on, one due customer in ten is held back and not announced. Only for a customer with a contact, never a marketplace buyer',
		// Announced where a person or an integration moves contacts on
		// purpose: the API and the panel's contact screens (add, edit, and
		// organizing selected contacts). The visitor-facing paths that file a
		// contact into a group - the checkout, the custom forms, the e-mail
		// preferences screen, the sign-ups - stay quiet, and so do the imports
		// and a contact's own deletion; the description says so.
		'contact_group.members_changed' => 'Contacts were put into or taken out of a contact group through the API or the contact screens (not forms, the checkout, e-mail preferences or imports)',
		'page.created'         => 'A page was created (not duplicated or imported pages)',
		// Page experiments (pg_experiment_sheet_move()): the panel and the
		// API alike. id, page_id, name and goal_kind follow; an end names
		// winner_variant_id (0 without a winner). A resume after a pause is
		// not a start.
		'experiment.started'   => 'A page experiment was started for the first time',
		'experiment.ended'     => 'A page experiment was ended, with or without a winner',
		'page.updated'         => 'A page was changed',
		// Prototype review (includes/fn/prototype_events.php): a guest's answer on
		// a prototype share link, through the viewer only. The guest's name,
		// note and words follow as data, with no tag or markup.
		'prototype.approved'   => 'A guest approved a page of a prototype share link asking approval (each Approve this page sent)',
		'prototype.changes_requested' => 'A guest requested changes on a page of a prototype share link asking approval, with a note',
		'prototype.commented'  => 'A guest commented on a prototype share link, a new thread or an answer (not the designer\'s answers)',
		// Content review (includes/fn/content_review.php): the general job,
		// once per item on its first run after the review date passed. id,
		// kind (page or record), name, user_id and person (0 and '' for
		// nobody's) and review_on follow.
		'content.review_due'   => 'A page or collection record passed its content review date (once per date)',
		'product_group.created' => 'A product group was created through the API or the Workspace',
		'product_group.updated' => 'A product group was changed',
		'product_group.deleted' => 'A product group was deleted or moved to the Recycle Bin through the API',
		// Shipping zones and tax zones (includes/fn/store_zones.php): announced
		// from the shared write functions, so the zone screens and the API
		// alike. id and name follow.
		'zone.created'         => 'A shipping zone was created',
		'zone.updated'         => 'A shipping zone was changed: its name, rates, countries or states',
		'zone.deleted'         => 'A shipping zone was deleted',
		'tax_zone.created'     => 'A tax zone was created',
		'tax_zone.updated'     => 'A tax zone was changed: its name, rate, countries or states',
		'tax_zone.deleted'     => 'A tax zone was deleted',
		// Shipping methods (includes/fn/shipping_methods.php): announced from
		// the shared write functions, so the screens and the API alike.
		'shipping_method.created' => 'A shipping method was created',
		'shipping_method.updated' => 'A shipping method was changed',
		'shipping_method.deleted' => 'A shipping method was deleted',
		// Currencies (includes/fn/store_currencies.php): announced from the
		// shared write functions, so the currency screens, the rate refresh
		// (button and scheduled job) and the API alike. id, code,
		// exchange_rate and base follow; a deletion carries id and code.
		'currency.created'     => 'A currency was created',
		'currency.updated'     => 'A currency was changed, or the rate refresh moved its exchange rate',
		'currency.deleted'     => 'A currency was deleted',
		// Offers (edit_offer_f.php): announced from the offer editor's save and
		// delete, its on/off switch, the Workspace and the API alike. id, code
		// and enabled follow; a deletion carries id and code.
		'offer.created'        => 'An offer was created or duplicated',
		'offer.updated'        => 'An offer was changed or switched on or off',
		'offer.deleted'        => 'An offer was deleted',
		// Uploads from the panel's file screen and writes through the API alike.
		// A design or theme import brings its own files in bulk and stays quiet,
		// for the same reason the contact import does.
		'file.created'         => 'A file was uploaded (not design or theme imports)',
		// Courses (pg_course_mark_done()): once per member and course, by
		// the "Mark as done" press that finished the last lesson.
		'course.completed'     => 'A member completed a course: the last of its lessons was marked as done (once per member and course; a completion after Reset progress is announced again)',
		// Satisfaction surveys (includes/fn/feedback_followup.php): every
		// answer the answer page writes, and once per answer a low score.
		'feedback.received'    => 'A person answered a satisfaction survey, or changed or completed their answer within 7 days (first tells which)',
		'feedback.detractor'   => 'A satisfaction survey answer became a low score (NPS 0-6, CSAT 1-2, effort 6-7); once per answer, with the follow-up\'s owner and task',
		// Volunteer shifts (includes/fn/volunteer_events.php): written after
		// the row and outside a shift's lock. A document is never sent.
		'volunteer.applied'    => 'A volunteer programme\'s form brought a new application (one a contact and programme; a second entry announces nothing)',
		'volunteer.approved'   => 'A volunteer programme\'s application was approved',
		'shift.signed_up'      => 'A volunteer took a place on a shift: signed up, moved up from the waitlist or took an offered place (how tells which)',
		'shift.unfilled'       => 'A shift still short of volunteers got its first call (the general job\'s pass or Call volunteers); once a shift, not when nobody could be asked',
		'volunteer.checked_in' => 'A volunteer checked in on a shift, by the place\'s QR poster or by a coordinator',
		'volunteer.hours_approved' => 'A coordinator approved a volunteer\'s hours, of a shift or worked outside one',
		'form.submitted'       => 'A visitor submitted a form',
		// Application programmes (pg_application_event_payload()): a
		// reviewer's sent review (application_my_reviews.php), and each
		// decision change, one by one or for ticked rows, and the waitlist
		// call (application_decisions.php).
		'application.scored'   => 'A reviewer sent their scores on an application to a programme (the reviewer and notes are never sent)',
		'application.decided'  => 'An application to a programme was accepted, rejected, waitlisted or declined, or its decision taken back, by a manager or the waitlist call',
		// The order's completion when the payment service confirmed it, or the
		// payment staff recorded for an offline one.
		'form.paid'            => 'The fee of a designed form\'s record was paid',
		// An order line that reserved a calendar event, once its order is
		// placed (includes/fn/order_completion.php,
		// pg_order_complete_line_reservation()): id is the event's;
		// recurrence_number, quantity, places, order_item_id, order_id, order_number,
		// contact_id, start_at and end_at (the reserved repeat's start and end, UTC) follow. GET /calendars/events/{id}/reservations lists
		// them. A cancellation does not give the spots back and is not
		// announced here (order.cancelled is).
		'calendar_event.reserved' => 'A placed order reserved spots on a calendar event (a cart that is not ordered yet is not announced)',
		// Such a line moved to another date or made smaller while it awaited
		// its payment (event_ticket_move.php, event_ticket_fewer.php), and a
		// day closed on the calendar (calendar_day_close.php), whoever did it.
		'calendar_event.reservation_moved' => 'The reservation of an order line was moved to another date or event',
		'calendar_event.reservation_reduced' => 'The reservation of an unpaid order was made smaller',
		'calendar_day.closed' => 'A day was closed on the calendar: its events\' dates were taken off (a single date removed is not announced)',
		// A ticket checked in at the door (event_check_in.php), once: a second
		// scan of a used ticket and an undone check-in are not announced. GET
		// /calendars/events/{id}/tickets lists an event's tickets.
		'ticket.checked_in' => 'An event ticket was checked in at the door (a second scan of the same ticket and an undone check-in are not announced)',
		// The submitted form screens' deletes and the API's alike (includes/fn/
		// submitted_form_writes.php); undoing an import stays quiet.
		'form.submission.deleted' => 'A form submission was deleted',
		// An e-mail campaign whose last recipient was dealt with (the job or
		// Send now), or an SMS campaign the job handed to the SMS queue.
		// channel email or sms; read the figures from /campaigns.
		'campaign.sent'        => 'An e-mail campaign finished sending, or an SMS campaign was queued'
	);

}

// The scope that may read each event's data, beside the catalogue: an
// application is told of an event only while it holds that scope, as it may
// read the same data through the API only then (api_webhook_hook_blocked()).
// A write scope gives its read. A module maps its own events through its
// seam (api_module_contributions('webhook_event_scopes')); an event that
// carries no data of the site, as webhook.test, needs no entry, and a test
// refuses a catalogue event without one.
function api_webhook_event_scopes() {

	require_once(dirname(__FILE__) . '/../modules.php');

	return api_webhook_core_event_scopes() + api_module_contributions('webhook_event_scopes');

}

// The core's own events and the read scope of their data.
function api_webhook_core_event_scopes() {

	return array(
		// The orders, their returns, packs and parcels, marketplace packages and
		// cart quotes: read under orders, as GET /orders, /returns,
		// /shipments/problems and /cart-quotes are.
		'order.created'                  => 'orders:read',
		'order.status_changed'           => 'orders:read',
		'order.shipped'                  => 'orders:read',
		'order.delivered'                => 'orders:read',
		'order.cancelled'                => 'orders:read',
		'order.refunded'                 => 'orders:read',
		'order.packed'                   => 'orders:read',
		'order.pack_short'               => 'orders:read',
		'order.return.requested'         => 'orders:read',
		'order.return.approved'          => 'orders:read',
		'order.return.received'          => 'orders:read',
		'order.return.refunded'          => 'orders:read',
		'order.withdrawal.received'      => 'orders:read',
		'order.withdrawal.handled'       => 'orders:read',
		'order.withdrawal.refused'       => 'orders:read',
		'order.proof.sent'               => 'orders:read',
		'order.proof.approved'           => 'orders:read',
		'order.proof.changes_requested'  => 'orders:read',
		'marketplace.order.imported'     => 'orders:read',
		'marketplace.order.cancelled'    => 'orders:read',
		'marketplace.order.shipped'      => 'orders:read',
		'shipment.problem'               => 'orders:read',
		'shipment.problem_resolved'      => 'orders:read',
		'cart_quote.created'             => 'orders:read',
		'cart_quote.applied'             => 'orders:read',
		'cart_quote.ordered'             => 'orders:read',
		'cart_quote.cancelled'           => 'orders:read',
		'ticket.checked_in'              => 'orders:read',
		'calendar_event.reservation_moved'   => 'orders:read',
		'calendar_event.reservation_reduced' => 'orders:read',
		'calendar_day.closed'            => 'calendars:read',
		'zone.created'                   => 'orders:read',
		'zone.updated'                   => 'orders:read',
		'zone.deleted'                   => 'orders:read',
		'tax_zone.created'               => 'orders:read',
		'tax_zone.updated'               => 'orders:read',
		'tax_zone.deleted'               => 'orders:read',
		'shipping_method.created'        => 'orders:read',
		'shipping_method.updated'        => 'orders:read',
		'shipping_method.deleted'        => 'orders:read',
		'currency.created'               => 'orders:read',
		'currency.updated'               => 'orders:read',
		'currency.deleted'               => 'orders:read',

		// A person's own data: contacts, their consents, subscriptions, surveys,
		// volunteering, courses, the mail and messages they sent; GET /customers,
		// /subscriptions, /feedback and /volunteer read it under customers.
		'customer.created'               => 'customers:read',
		'customer.updated'               => 'customers:read',
		'customer.deleted'               => 'customers:read',
		'customer.consent_changed'       => 'customers:read',
		'customer.rhythm_stage_changed'  => 'customers:read',
		'customer.hot'                   => 'customers:read',
		'customer.returned'              => 'customers:read',
		'customer.reorder_due'           => 'customers:read',
		'subscription.renewed'           => 'customers:read',
		'subscription.failed'            => 'customers:read',
		'subscription.cancelled'         => 'customers:read',
		'subscription.paused'            => 'customers:read',
		'subscription.resumed'           => 'customers:read',
		'subscription.skipped'           => 'customers:read',
		'subscription.skip_taken_back'   => 'customers:read',
		'affiliate.applied'              => 'customers:read',
		'affiliate.approved'             => 'customers:read',
		'mail.bounced'                   => 'customers:read',
		'mail.complained'                => 'customers:read',
		'whatsapp.received'              => 'customers:read',
		'course.completed'               => 'customers:read',
		'feedback.received'              => 'customers:read',
		'feedback.detractor'             => 'customers:read',
		'volunteer.applied'              => 'customers:read',
		'volunteer.approved'             => 'customers:read',
		'shift.signed_up'                => 'customers:read',
		'shift.unfilled'                 => 'customers:read',
		'volunteer.checked_in'           => 'customers:read',
		'volunteer.hours_approved'       => 'customers:read',

		// Store credit is a spendable card (GET /customers/{id}/credit).
		'credit.issued'                  => 'gift_cards:read',
		'credit.used'                    => 'gift_cards:read',
		'credit.expired'                 => 'gift_cards:read',
		'referral.rewarded'              => 'gift_cards:read',

		'commission.status_changed'      => 'commissions:read',

		// Products, their groups and stock (GET /products, /product-groups,
		// /inventory).
		'product.created'                => 'products:read',
		'product.updated'                => 'products:read',
		'product.deleted'                => 'products:read',
		'inventory.changed'              => 'products:read',
		'stock.low'                      => 'products:read',
		'product_group.created'          => 'products:read',
		'product_group.updated'          => 'products:read',
		'product_group.deleted'          => 'products:read',

		// A review is a comment on a product (GET /products/{id}/reviews).
		'product.review.created'         => 'comments:read',

		'booking.created'                => 'bookings:read',
		'booking.confirmed'              => 'bookings:read',
		'booking.rescheduled'            => 'bookings:read',
		'booking.cancelled'              => 'bookings:read',
		'booking.completed'              => 'bookings:read',

		'queue.joined'                   => 'queue:read',
		'queue.called'                   => 'queue:read',
		'queue.served'                   => 'queue:read',
		'queue.no_show'                  => 'queue:read',

		'user.created'                   => 'users:read',
		'user.updated'                   => 'users:read',
		'user.deleted'                   => 'users:read',

		'contact_group.members_changed'  => 'contact_groups:read',

		'page.created'                   => 'pages:read',
		'page.updated'                   => 'pages:read',

		'experiment.started'             => 'experiments:read',
		'experiment.ended'               => 'experiments:read',

		// A prototype is a design's drafts shared by a link (GET
		// /design/designs/{id}/prototype-comments).
		'prototype.approved'             => 'design:read',
		'prototype.changes_requested'    => 'design:read',
		'prototype.commented'            => 'design:read',

		'content.review_due'             => 'content_review:read',

		'offer.created'                  => 'offers:read',
		'offer.updated'                  => 'offers:read',
		'offer.deleted'                  => 'offers:read',

		'file.created'                   => 'files:read',

		// Submissions, and the application programmes built on forms (GET /forms,
		// /application-programs).
		'form.submitted'                 => 'forms:read',
		'form.paid'                      => 'forms:read',
		'form.submission.deleted'        => 'forms:read',
		'application.scored'             => 'forms:read',
		'application.decided'            => 'forms:read',

		'calendar_event.reserved'        => 'calendars:read',

		'campaign.sent'                  => 'campaigns:read'
	);

}

// Whether $granted (an application's scopes as stored or as in force) holds
// $needed: the scope itself, or for a read the write of the same group, which
// gives it (api_scopes_expand()). Written here as well because queueing runs
// on every screen, where the API's scope list is not loaded. Pure.
function api_webhook_scope_held($granted, $needed) {

	$needed = (string)$needed;

	if ($needed === '') {

		return true;

	}

	if (!is_array($granted)) {

		return false;

	}

	if (in_array($needed, $granted, true)) {

		return true;

	}

	return (substr($needed, -5) === ':read') && in_array(substr($needed, 0, -5) . ':write', $granted, true);

}

// The scopes $granted lacks for the events of a subscription, each with the
// events it keeps away: scope => event names, in the order the events are
// listed. Empty when every event may be delivered. $map is
// api_webhook_event_scopes(). Pure.
function api_webhook_hook_blocked($events, $granted, $map) {

	$blocked = array();

	foreach ((array)$events as $event) {

		$event = (string)$event;

		$scope = isset($map[$event]) ? (string)$map[$event] : '';

		if (!api_webhook_scope_held($granted, $scope)) {

			$blocked[$scope][] = $event;

		}

	}

	return $blocked;

}

// Loads the modules, the whole Workspace and the ERP with them (40 MB without
// OPcache).
function api_webhook_event_is_valid($event) {

	$events = api_webhook_events();

	return isset($events[$event]);

}

// Whether one of these subscriptions (rows with their events as stored)
// listens to $event. Pure.
function api_webhook_event_listened($hooks, $event) {

	foreach ((array)$hooks as $hook) {

		if (in_array($event, (array)json_decode((string)$hook['events'], true), true)) {

			return true;

		}

	}

	return false;

}

// Put an event on the queue for every webhook that asked for it.
//
// Called from wherever the thing actually happens - the checkout, the order
// screen, the API's own writes - and deliberately cheap: a lookup and an insert
// per subscriber, no network.
//
// $recorded: the caller (pg_announce()) has kept the event for the workspace
// already. Everybody else calls this directly, so it is kept here, before the
// look for webhooks - a site with none is the usual case and its workspace
// still wants to hear about the order.
function api_webhook_enqueue($event, $payload, $recorded = false) {

	if (!defined('DB_CONNECTED') || (!$recorded && !api_webhook_event_is_valid($event))) {

		return 0;

	}

	if (!$recorded && function_exists('pg_event_record')) {

		pg_event_record($event, (array)$payload);

	}

	// A site with no webhooks is the normal case, and it should cost one indexed
	// read and nothing else.
	//
	// The application is joined in rather than assumed. A subscription belongs to
	// one, and it has to answer two questions before anything is queued for it:
	// is that application still here, and is it still allowed in. Without the
	// join a deleted application leaves rows that no screen lists - the panel
	// shows subscriptions under their application - while this keeps delivering
	// them, and switching an application off stops it asking without stopping the
	// site from telling it.
	//
	// A subscription may be narrowed to one group of workspace channels
	// (channel_group_id, 2026.4.10). Before the upgrade has added the column
	// every subscription is a whole-site one, as it always was.
	$narrowed = api_webhook_channel_groups_ready();

	// An event meant for one application, such as its mention in a workspace
	// channel, is queued for that application's subscriptions and nobody
	// else's, whatever else listens to the event; one that names no
	// application is queued for nobody.
	$addressed = api_webhook_event_app_id($event, $payload);

	if ($addressed < 0) {

		return 0;

	}

	// A failing subscription is still told: its events are kept until the
	// operator fixes the address and retries (api_webhook_queue_hold()).
	$hooks = db_items("SELECT api_webhooks.id, api_webhooks.app_id, api_webhooks.events, api_webhooks.status, api_apps.scopes AS app_scopes,
			api_apps.owner_user_id AS app_owner_user_id, " . api_app_state_columns('app_')
		. ($narrowed ? ", api_webhooks.channel_group_id" : "") . "
		FROM api_webhooks
		INNER JOIN api_apps ON api_apps.id = api_webhooks.app_id" . api_app_state_join() . "
		WHERE api_webhooks.status IN ('active', 'failing') AND api_apps.status = 'active'");

	// The name is checked last, for an event somebody listens to: on a server
	// with little memory a save that asked the modules first stopped after its
	// record was written, and the person got an empty page.
	if (!is_array($hooks) || !api_webhook_event_listened($hooks, $event) || !api_webhook_event_is_valid($event)) {

		return 0;

	}

	$created_at = gmdate('Y-m-d\TH:i:s\Z');

	$body = api_webhook_body($event, $payload, $created_at);

	if ($body === null) {

		return 0;

	}

	$queued = 0;

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');

	// The groups the event's channel is in, read once for all the narrowed
	// subscriptions and only when there is one.
	$groups = null;

	// The scope that may read each event's data: an application whose calls
	// would be refused it now is sent nothing of it.
	$scopes = api_webhook_event_scopes();

	foreach ($hooks as $hook) {

		if (($addressed > 0) && ((int)$hook['app_id'] !== $addressed)) {

			continue;

		}

		$refusal = api_webhook_hook_refusal($hook, $event, $scopes, time(), function () use (&$groups, $event, $payload) {

			if ($groups === null) {

				$groups = api_webhook_event_channel_groups($event, $payload);

			}

			return $groups;

		});

		if ($refusal['scope'] !== '') {

			api_webhook_scope_skip_note((int)$hook['id'], api_webhook_hook_app($hook), $refusal['scope']);

		}

		if ($refusal['why'] !== '') {

			continue;

		}

		// A stored title that names a record is told by the application's scopes
		// and by what its owner may see.
		$read = ws_app_answer_as_read($payload, function () use ($hook) {

			return api_webhook_app_scopes(api_webhook_hook_app($hook));

		}, function () use ($hook) {

			$owner = pg_load_user_row(api_webhook_hook_app($hook)['owner_user_id']);

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

			return is_array($owner) ? ws_viewer($owner) : null;

		});

		// So is the box a flow's run tells of.
		if (strncmp((string)$event, 'workspace.flow.run.', 19) === 0) {

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
			$owner = pg_load_user_row(api_webhook_hook_app($hook)['owner_user_id']);

			$read = ws_flow_event_as_read($read, api_webhook_app_scopes(api_webhook_hook_app($hook)),
				is_array($owner) ? array('channel_app' => (int)$hook['app_id']) + ws_viewer($owner) : null);

		}

		// A field that needs a permission of its own goes empty without it.
		$read = api_webhook_data_as_held($read, api_webhook_app_scopes(api_webhook_hook_app($hook)), $event, api_webhook_event_field_scopes());

		$told = ($read === $payload) ? $body : api_webhook_body($event, $read, $created_at);

		if ($told === null) {

			continue;

		}

		db("INSERT INTO api_webhook_queue
			(webhook_id, event, payload, attempts, next_attempt_at, created_timestamp)
			VALUES (
				'" . (int)$hook['id'] . "',
				'" . escape($event) . "',
				'" . escape($told) . "',
				'0',
				" . (api_webhook_queue_hold($hook['status']) ? "'0'" : "UNIX_TIMESTAMP()") . ",
				UNIX_TIMESTAMP()
			)");

		$queued++;

	}

	return $queued;

}

// Why $event is not queued for a subscription: why '' when it is, else
// 'event' (it does not listen to it), 'application' (the application is
// stopped, expired or without its owner, so the API refuses it too), 'scope'
// (its calls may not read the event's data now; scope names the permission)
// or 'group' (it is narrowed to a channel group the event is not in). The
// queue asks it of every subscription, and the Workspace's @ list of those a
// mention would go to, so what the list offers is what the queue sends.
// $hook is a subscription's row with app_scopes, app_owner_user_id and
// api_app_state_columns('app_'); $scopes is api_webhook_event_scopes();
// $groups gives the ids of the event's groups and is called only for a
// narrowed subscription.
function api_webhook_hook_refusal($hook, $event, $scopes, $now, $groups) {

	$events = json_decode((string)$hook['events'], true);

	if (!is_array($events) || !in_array($event, $events, true)) {

		return array('why' => 'event', 'scope' => '');

	}

	if (!api_webhook_app_usable(api_app_state_row($hook, 'app_'), $now)) {

		return array('why' => 'application', 'scope' => '');

	}

	$lost = api_webhook_scope_lost(api_webhook_app_scopes(api_webhook_hook_app($hook)), $event, $scopes);

	if ($lost !== '') {

		return array('why' => 'scope', 'scope' => $lost);

	}

	$group_id = isset($hook['channel_group_id']) ? (int)$hook['channel_group_id'] : 0;

	if (($group_id > 0) && !in_array($group_id, call_user_func($groups), true)) {

		return array('why' => 'group', 'scope' => '');

	}

	return array('why' => '', 'scope' => '');

}

// Whether an application may be queued for and sent events at $now: active,
// not past its expiry date (0 is none), and not a key whose owner is
// disabled or deleted. The same test the API makes of its key
// (api_authenticate()): a key whose expiry is this second still works. A
// missing application (status null) may not. $app is an api_app_state_row();
// the answer is the one Application Access shows. Pure.
function api_webhook_app_usable($app, $now) {

	return api_app_hooks_blocked($app, $now) === '';

}

// One bell line to the administrators the first time a subscription is
// skipped for a scope: once per subscription, kept while its bell row is
// (form_id the subscription, order_id the application, title the scope). The
// action is webhook_scope for a scope the application was not given and
// webhook_owner for one its owner may not hand on, as the way out differs; a
// module switched off for the whole site is nobody's to repair here. The
// Events tab says the same on the subscription for as long as it lasts.
function api_webhook_scope_skip_note($webhook_id, $app, $scope) {

	static $told = array();

	if (isset($told[$webhook_id]) || !function_exists('create_notification')) {

		return;

	}

	$told[$webhook_id] = true;

	$actions = array('application' => 'webhook_scope', 'owner' => 'webhook_owner');

	$cause = api_webhook_app_lost_cause($app, $scope);

	if (!isset($actions[$cause])) {

		return;

	}

	if (db_value("SELECT id FROM notifications WHERE action = '" . $actions[$cause] . "' AND form_id = '" . (int)$webhook_id . "' LIMIT 1")) {

		return;

	}

	create_notification(array(
		'action'   => $actions[$cause],
		'type'     => 'warning',
		'title'    => $scope,
		'form_id'  => (int)$webhook_id,
		'order_id' => (int)$app['id'],
		'user'     => 'system'
	));

}

// The body every subscriber of an event is sent: the envelope as JSON,
// written by pg_json_encode_answer() so that bytes which are not UTF-8 (a
// name cut inside a character, a legacy row) become U+FFFD instead of making
// json_encode() answer false, which queued and signed an empty body no
// receiver could read. Null when the payload cannot be written at all (INF or
// NAN): nothing is queued then. Pure.
function api_webhook_body($event, $payload, $created_at) {

	return pg_json_encode_answer(array(
		'event'      => (string)$event,
		'created_at' => (string)$created_at,
		'data'       => $payload
	));

}

// The body of an event's sample sent by POST /webhooks/{id}/test: the
// envelope of a real event with test: true beside it, so a receiver can tell
// a sample from the real thing by the body as well as by X-Pinegrap-Test.
// Pure.
function api_webhook_sample_body($event, $sample, $created_at) {

	return pg_json_encode_answer(array(
		'event'      => (string)$event,
		'created_at' => (string)$created_at,
		'data'       => $sample,
		'test'       => true
	));

}

// Whether a queued body is a sample (api_webhook_sample_body()): test: true
// in the envelope, not inside data. Most bodies are not, and are told apart
// without decoding them. Pure.
function api_webhook_body_is_test($body) {

	if (strpos((string)$body, '"test":true') === false) {

		return false;

	}

	$envelope = json_decode((string)$body, true);

	return is_array($envelope) && isset($envelope['test']) && ($envelope['test'] === true);

}

// The headers of one delivery: the event, the queue row as the delivery id,
// the signature, and X-Pinegrap-Test: 1 on a sample. Pure.
function api_webhook_delivery_headers($event, $delivery_id, $secret, $timestamp, $body) {

	$headers = array(
		'Content-Type: application/json',
		'X-Pinegrap-Event: ' . $event,
		'X-Pinegrap-Delivery: ' . (int)$delivery_id,
		'X-Pinegrap-Signature: t=' . $timestamp . ',v1=' . api_webhook_signature($secret, $timestamp, $body)
	);

	if (api_webhook_body_is_test($body)) {

		$headers[] = 'X-Pinegrap-Test: 1';

	}

	return $headers;

}

// Why the sample of $event may not be sent to a subscription listening to
// $listened: 'not_listened' for an event it does not listen to, 'no_sample'
// for one whose sample is not written yet, '' when it may. Pure.
function api_webhook_sample_refusal($event, $listened, $payloads) {

	if (((string)$event === '') || !in_array((string)$event, (array)$listened, true)) {

		return 'not_listened';

	}

	return isset($payloads[$event]['sample']) ? '' : 'no_sample';

}

// Whether an event for a subscription in this status is queued on hold rather
// than for sending: attempts 0 and next_attempt_at 0, which the dispatcher
// does not pick up. A failing subscription's address stopped answering; trying
// every new event against it would only add failures, and dropping
// them is how an integration is found broken a week later. Held rows go out
// only when somebody retries (Send again on the Events tab, POST
// /webhooks/{id}/retry): not on a successful delivery, a resume or PATCH
// status=active, so events meant for an old address never reach a new one
// unasked. Like a row that ran out of attempts, one held for a week is swept.
function api_webhook_queue_hold($status) {

	return ((string)$status === 'failing');

}

// Has the database the column that narrows a subscription to a group of
// workspace channels (2026.4.10, 10.76)? Asked before any read names it.
function api_webhook_channel_groups_ready() {

	return function_exists('pg_schema_has') && pg_schema_has('api_webhooks', 'channel_group_id');

}

// The workspace channel groups an event happened in, nearest first: what a
// narrowed subscription is matched against. For an event about a group itself
// (workspace.channel_group.*) that is the group and the groups it is in. The
// workspace answers it (ws_webhook_event_groups()); with the workspace
// switched off, or for an event that happened in no channel, it is empty and
// a narrowed subscription hears nothing.
function api_webhook_event_channel_groups($event, $payload) {

	if (!function_exists('ws_webhook_event_groups')) {

		return array();

	}

	return array_map('intval', (array)ws_webhook_event_groups($event, (array)$payload));

}

// The one application an event is for: its id, 0 when every subscription
// listening to the event hears it, -1 when it is for an application the event
// does not name, which nobody hears. Only the workspace addresses an event
// today - a mention of an application goes to that application alone
// (ws_webhook_event_app_id()). Its events are in the catalogue only while
// its api.php is loaded (api_module_contributions()), and that loads the
// function asked here, so a workspace event is never valid without it; with
// the workspace off every event is for every subscriber, as before.
function api_webhook_event_app_id($event, $payload) {

	if (!function_exists('ws_webhook_event_app_id')) {

		return 0;

	}

	return (int)ws_webhook_event_app_id($event, (array)$payload);

}

// Everything an application's subscriptions own, removed with it.
//
// Deleting the application row on its own is what leaves a subscription behind
// with nothing pointing at it: the panel lists subscriptions under their
// application, so a row whose application is gone cannot be seen or stopped
// there, and until the dispatcher learned to check, the address kept being
// delivered to. Called from every path that removes an application.
function api_webhooks_delete_for_app($app_id) {

	$app_id = (int)$app_id;

	if ($app_id < 1) {

		return 0;

	}

	$ids = db_items("SELECT id FROM api_webhooks WHERE app_id = '" . $app_id . "'");

	if (!is_array($ids) || empty($ids)) {

		return 0;

	}

	$list = array();

	foreach ($ids as $row) {

		$list[] = (int)$row['id'];

	}

	db("DELETE FROM api_webhook_queue WHERE webhook_id IN (" . implode(',', $list) . ")");

	db("DELETE FROM api_webhooks WHERE app_id = '" . $app_id . "'");

	return count($list);

}

// The signature a receiver checks.
//
// The timestamp is signed with the body rather than sent beside it, so a
// captured call cannot be replayed tomorrow with the clock moved on: the
// receiver refuses anything whose timestamp is not within a few minutes, and the
// timestamp cannot be edited without breaking the signature.
function api_webhook_signature($secret, $timestamp, $body) {

	return hash_hmac('sha256', $timestamp . '.' . $body, $secret);

}

// How long to wait before trying again. Seven attempts over about a day and
// nine hours (the waits add up to 32 hours 36 minutes): a receiver that is
// down over a night still gets its events, and a dead address stops being
// retried on the second day.
function api_webhook_backoff($attempts) {

	$schedule = array(60, 300, 1800, 7200, 21600, 86400);

	$index = (int)$attempts - 1;

	if ($index < 0) { $index = 0; }

	if ($index >= count($schedule)) {

		return 0;

	}

	return $schedule[$index];

}

// The first attempt and one after each wait of api_webhook_backoff().
function api_webhook_max_attempts() {

	return 7;

}

// The failed attempts of one delivery after which its subscription is marked
// failing: new events are then held and the operator is told. It comes before
// the last attempt, so nobody learns a day later that an address is silent.
function api_webhook_failing_after() {

	return 6;

}

// How many event subscriptions one application may hold. POST /webhooks
// refuses the next one with 409 too_many_webhooks and names this number. The
// dispatcher is bounded by time, not rows, so 50 subscribers of one event are
// 50 queue rows that drain over as many runs as their receivers need.
function api_webhook_subscription_limit() {

	return 50;

}

function api_webhook_subscription_limit_reached($count) {

	return (int)$count >= api_webhook_subscription_limit();

}

// The activity log line for a delivery given up after its last attempt. The
// address is cut to scheme and host (pg_ops_alert_mask_url()): the log is read
// by every manager and by API apps with site_log:read, and Slack, Discord and
// Zapier addresses carry their secret in the path. Pure.
function api_webhook_given_up_note($url, $attempts, $error) {

	return lang(array(
		'string' => 'A webhook delivery to {var:1} was given up after {var:2} attempts: {var:3}',
		'vars'   => array(pg_ops_alert_mask_url($url), (int)$attempts, (string)$error)
	));

}

// Gives up, without sending, the due rows whose claims alone have used up the
// attempts: api_webhook_dispatch() counts an attempt in the claim, so a row
// comes here when the outcome of its last attempt was never written (the
// write failed, or the process ended during the send). The row is kept and
// marked as any other given-up one, with its line in the activity log. The
// subscription's status is left as the deliveries wrote it: nothing says the
// receiver refused. A row whose subscription or chat target is gone is
// dropped, as at delivery.
function api_webhook_give_up_spent() {

	$rows = db_items("SELECT id, webhook_id, attempts, next_attempt_at, last_error
		FROM api_webhook_queue
		WHERE next_attempt_at > 0 AND next_attempt_at <= UNIX_TIMESTAMP()
		  AND attempts >= '" . api_webhook_max_attempts() . "'
		ORDER BY next_attempt_at ASC, id ASC
		LIMIT 100");

	foreach ((array)$rows as $row) {

		$error = ((string)$row['last_error'] !== '')
			? (string)$row['last_error']
			: lang('The outcome of the last attempt was not recorded.');

		if ((int)$row['webhook_id'] === 0) {

			$note = pg_notify_given_up_note(pg_notify_row_target($row['id']), $row['attempts'], $error);

		} else {

			$hook = db_item("SELECT url, status FROM api_webhooks WHERE id = '" . (int)$row['webhook_id'] . "' LIMIT 1");

			$note = ($hook && ($hook['status'] !== 'disabled'))
				? api_webhook_given_up_note($hook['url'], $row['attempts'], $error)
				: '';

		}

		if ($note === '') {

			db("DELETE FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

			continue;

		}

		// Only the run that marks the row writes its line.
		$marked = db("UPDATE api_webhook_queue SET
				next_attempt_at = 0,
				last_error = '" . escape(mb_substr($error, 0, 500, 'UTF-8')) . "'
			WHERE id = '" . (int)$row['id'] . "' AND next_attempt_at = '" . (int)$row['next_attempt_at'] . "'
			  AND attempts = '" . (int)$row['attempts'] . "'");

		if ($marked && (mysqli_affected_rows(db::$con) === 1)) {

			log_activity($note, 'SYSTEM');

		}

	}

}

// The write a delivery's outcome makes to its subscription: 'active' with the
// time of the success, or 'failing' after api_webhook_failing_after() attempts. A subscription
// switched off while the delivery was on its way (Stop on the Events tab, a
// channel group taken away) keeps 'disabled': the answer of a delivery
// already sent does not switch it back on. Pure.
function api_webhook_status_after_delivery_sql($id, $status) {

	$set = ($status === 'active')
		? "status = 'active', last_success = UNIX_TIMESTAMP()"
		: "status = 'failing'";

	return "UPDATE api_webhooks SET " . $set . "
		WHERE id = '" . (int)$id . "' AND status <> 'disabled'";

}

// The next due row for the dispatcher, leaving out the subscriptions in
// $skipped (their delivery failed earlier in this run), and the chat
// notifications (webhook_id 0) once one of them failed in this run. A
// subscription whose last delivery failed comes after all the others: two
// receivers that time out would otherwise spend every run on their overdue
// rows, for as long as those are tried. Pure.
function api_webhook_due_row_sql($skipped, $skip_chat = false) {

	$ids = array();

	foreach ((array)$skipped as $id) {

		if ((int)$id > 0) {

			$ids[(int)$id] = "'" . (int)$id . "'";

		}

	}

	return "SELECT id, webhook_id, event, attempts, next_attempt_at
		FROM api_webhook_queue
		WHERE next_attempt_at > 0 AND next_attempt_at <= UNIX_TIMESTAMP()
		  AND attempts < '" . api_webhook_max_attempts() . "'"
		. (empty($ids) ? "" : "
		  AND webhook_id NOT IN (" . implode(', ', $ids) . ")")
		. ($skip_chat ? "
		  AND webhook_id <> '0'" : "") . "
		ORDER BY webhook_id IN (SELECT id FROM api_webhooks WHERE last_failure > last_success) ASC, next_attempt_at ASC, id ASC
		LIMIT 1";

}

// Send one queued row, as it was read before its claim: the claim has already
// counted this attempt, and the outcome writes that same number. Answers true
// when it is done with - delivered, or given up on - and false when it is
// waiting for another attempt. $reached is set
// to whether the receiver took the row: false after a failed attempt, given
// up or not, so the dispatcher can leave that receiver for the rest of its
// run.
function api_webhook_deliver($row, &$reached = null) {

	$reached = true;

	// A chat notification (Slack, Teams, Telegram): its target is a sealed
	// entry, not a subscription, and its body is sent as built, without the
	// envelope or a signature (includes/fn/notify_channels.php).
	if ((int)$row['webhook_id'] === 0) {

		return function_exists('pg_notify_deliver') ? pg_notify_deliver($row, $reached) : true;

	}

	$hook = db_item("SELECT api_webhooks.id, api_webhooks.app_id, api_webhooks.url,
			api_webhooks.secret, api_webhooks.status, api_apps.scopes AS app_scopes,
			api_apps.owner_user_id AS app_owner_user_id, " . api_app_state_columns('app_') . "
		FROM api_webhooks
		LEFT JOIN api_apps ON api_apps.id = api_webhooks.app_id" . api_app_state_join() . "
		WHERE api_webhooks.id = '" . (int)$row['webhook_id'] . "' LIMIT 1");

	if (!$hook || $hook['status'] === 'disabled'
		|| !api_webhook_app_usable(api_app_state_row($hook, 'app_'), time())) {

		// The subscription is gone or switched off, or the application behind
		// it is, its key has expired or its owner is disabled or deleted; the
		// queued event has nowhere to go and is dropped rather than retried
		// forever. The application is checked here as well as at queue time
		// because a row queued a minute ago outlives the application that asked
		// for it. A missing application leaves app_status null, which is not
		// 'active' either.
		db("DELETE FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

		return true;

	}

	// The application's calls lost the event's data after the row was queued
	// (a retry ladder runs for hours, a held row waits a week for Send
	// again): it is sent nothing they would be refused now, as at queue time,
	// and the administrators get the same bell line.
	$app = api_webhook_hook_app($hook);

	$lost = api_webhook_scope_lost(api_webhook_app_scopes($app), $row['event'], api_webhook_event_scopes());

	if ($lost !== '') {

		db("DELETE FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

		api_webhook_scope_skip_note((int)$hook['id'], $app, $lost);

		return true;

	}

	// A field's own permission lost since then empties that field alone.
	$body = api_webhook_body_as_held($row['payload'], api_webhook_app_scopes($app), $row['event'], api_webhook_event_field_scopes());

	if ($body === null) {

		db("DELETE FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

		return true;

	}

	$timestamp = (string)time();

	$headers = api_webhook_delivery_headers($row['event'], $row['id'], $hook['secret'], $timestamp, $body);

	$outcome = api_http_post($hook['url'], $body, $headers, 10);

	// A database restarted while the receiver answered would leave the row
	// queued, and the same event would be delivered again.
	if (function_exists('pg_db_guard_wait_back')) {
		pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
	}

	$attempts = (int)$row['attempts'] + 1;

	if ($outcome['ok']) {

		db("DELETE FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

		db(api_webhook_status_after_delivery_sql($hook['id'], 'active'));

		return true;

	}

	$reached = false;

	$error = ($outcome['error'] !== '') ? $outcome['error'] : ('HTTP ' . $outcome['status']);

	$retry_in = api_http_should_retry($outcome) ? api_webhook_backoff($attempts) : 0;

	$exhausted = ($retry_in === 0 || $attempts >= api_webhook_max_attempts());

	db("UPDATE api_webhook_queue SET
			attempts = '" . $attempts . "',
			last_status_code = '" . (int)$outcome['status'] . "',
			last_error = '" . escape(mb_substr($error, 0, 500, 'UTF-8')) . "',
			next_attempt_at = '" . ($exhausted ? 0 : (time() + $retry_in)) . "'
		WHERE id = '" . (int)$row['id'] . "'");

	db("UPDATE api_webhooks SET last_failure = UNIX_TIMESTAMP()
		WHERE id = '" . (int)$hook['id'] . "'");

	// The subscription is marked, not deleted: the operator has to see that
	// their address stopped answering, and silently dropping events is how
	// an integration is discovered to be broken a week later.
	if ($exhausted || ($attempts >= api_webhook_failing_after())) {

		db(api_webhook_status_after_delivery_sql($hook['id'], 'failing'));

	}

	if ($exhausted) {

		log_activity(api_webhook_given_up_note($hook['url'], $attempts, $error), 'SYSTEM');

		return true;

	}

	return false;

}

// The cron's pass. Bounded by wall clock rather than row count: a run that
// starts is expected to end, and a hundred slow receivers would otherwise hold
// the job open past the next tick.
function api_webhook_dispatch($seconds = 20) {

	if (!defined('DB_CONNECTED')) {

		return array('sent' => 0, 'failed' => 0);

	}

	$deadline = microtime(true) + $seconds;

	$sent = 0;

	$failed = 0;

	// Subscriptions whose delivery failed in this run. A receiver that times
	// out costs the whole timeout on every row, so trying its other rows
	// would spend the run on it while every other subscription waits; they
	// stay due and go on a later run.
	$skipped = array();

	// The chat targets (webhook_id 0) share no subscription id, so after a
	// failed chat row the run leaves them all to its next pass.
	$skip_chat = false;

	api_webhook_give_up_spent();

	while (microtime(true) < $deadline) {

		$row = db_item(api_webhook_due_row_sql($skipped, $skip_chat));

		if (!$row) {

			break;

		}

		// Claimed before it is sent, so a second cron overlapping this one does
		// not deliver the same row twice. The claim holds only while the row
		// still has the time this run read: a run that read it too and claimed
		// it first has moved it on, and this one leaves it. The attempt is
		// counted here, before the send, so the limit holds when the outcome
		// cannot be written or the process ends during the send.
		$claimed = db("UPDATE api_webhook_queue SET next_attempt_at = UNIX_TIMESTAMP() + 120, attempts = attempts + 1
			WHERE id = '" . (int)$row['id'] . "' AND next_attempt_at = '" . (int)$row['next_attempt_at'] . "'
			  AND attempts = '" . (int)$row['attempts'] . "'");

		// The same row would be read again at once.
		if (!$claimed) {

			break;

		}

		if (mysqli_affected_rows(db::$con) !== 1) {

			continue;

		}

		// Read once the row is this run's: an erasure may have taken a
		// person out of it since it was found due.
		$row['payload'] = db_value("SELECT payload FROM api_webhook_queue WHERE id = '" . (int)$row['id'] . "'");

		if (!is_string($row['payload'])) {

			continue;

		}

		$reached = true;

		if (api_webhook_deliver($row, $reached)) {

			$sent++;

		} else {

			$failed++;

		}

		if (!$reached && ((int)$row['webhook_id'] > 0)) {

			$skipped[] = (int)$row['webhook_id'];

		} elseif (!$reached) {

			$skip_chat = true;

		}

	}

	// Rows that ran out of attempts are kept for a week so the panel can show
	// what happened, then swept.
	db("DELETE FROM api_webhook_queue
		WHERE next_attempt_at = 0 AND created_timestamp < '" . (time() - 604800) . "'");

	return array('sent' => $sent, 'failed' => $failed);

}
