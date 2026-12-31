<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what happens on the site, heard in the workspace: a new order,
 * an order shipped, a form submitted, a product low in stock.
 *
 * The event is kept where it is announced (pg_event_record(),
 * includes/fn/events.php): one row in ws_events_in, nothing more, because a
 * visitor is waiting for the checkout or the form to answer. The workspace's
 * own run takes the rows later (ws_events_process(), at the start of
 * ws_scheduled_run(): the open screen's ws_tick, the general job, the
 * workspace's job), oldest first, at most WS_EVENTS_BATCH a run, and does two
 * things with each:
 *
 * - the scheduled actions with an event rule that matches it are queued, one
 *   start each, the event carried with the start (the way a join rule queues
 *   its greeting), so the run that follows carries them out with the
 *   placeholders of the event filled in (scheduled.php);
 * - the channels that watch the record it is about hear about it in a line:
 *   a channel whose customer placed the order, a channel where the order,
 *   the product or the contact was tagged. The line names the record with its
 *   tag and says what happened - never an amount or an address - so the tag
 *   is drawn for each reader by their own rights and nothing is shown to a
 *   member that they could not open. A channel may switch this off
 *   (ws_channels.watch); discussions and guests' rooms never hear it. The
 *   same line is not written twice in WS_WATCH_QUIET seconds.
 *
 * A taken row is kept for WS_EVENTS_KEEP seconds and then swept.
 *
 * The workspace's own events start scheduled actions the same way: a task
 * completed, moved to another status or gone overdue, an approval request
 * settled, a guest writing in their room, a row of a workflow table added,
 * changed or deleted (ws_events_own(); a row only starts a flow's row box).
 * They are kept by ws_event(), called where each happens (tasks.php,
 * reminders.php, approvals.php, guests.php, wtable_shares.php), and only
 * while an active action waits for
 * that event, so a site that automates none of them writes nothing more. A
 * rule may be narrowed to one channel; an action is started only by what
 * its creator may read - the task, the channel of the request, the guest's
 * room - and an event caused by a scheduled action's own run carries that
 * run's chain depth, so two actions that cause each other's events stop at
 * WS_SCHEDULED_CHAIN_DEPTH. None of them is written into a watching channel.
 * A box of a flow's run that waits for a task counts as waiting for its
 * status change too, and the event wakes it (flow_runs.php).
 *
 * A submitted form tagged in a message (<#form:N>) is drawn with a small card
 * under the message: the first fields of the submission and a link to it,
 * for a reader who may open the submission.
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
 * The most events one run takes.
 */
define('WS_EVENTS_BATCH', 200);

/**
 * Seconds a taken event is kept before it is swept.
 */
define('WS_EVENTS_KEEP', 604800);

/**
 * Seconds in which a channel is not told the same thing twice.
 */
define('WS_WATCH_QUIET', 600);

/**
 * The most channels one event is written into.
 */
define('WS_WATCH_CHANNELS', 20);

/**
 * Seconds after which joins that wait for something with no known time (a
 * paused flow, as many runs open as a flow has) are looked at again.
 */
define('WS_STARTS_LOOK', 600);

/**
 * The most fields the card of a submitted form shows.
 */
define('WS_FORM_CARD_FIELDS', 4);

/**
 * Is the inbox of the site's events there (2026.4.8, 8.85)?
 *
 * @return bool
 */
function ws_events_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_events_in');
    }

    return $ready;
}

/**
 * Can a channel be told about the records it watches (2026.4.8, 8.85)?
 *
 * @return bool
 */
function ws_watch_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('ws_channels', 'watch');
    }

    return $ready;
}

/**
 * The events a scheduled action can start on: what it is called, how the
 * rule says it, what kind of record it is about, the right the creator needs
 * to see that record, and the one filter it takes (page: which form; status:
 * which order status; task_status: the status a task moves to; outcome: how
 * an approval request ended; group: which contact group). The workspace's own events may also be
 * narrowed to one channel (channel). The shop's events only where the shop
 * is on.
 *
 * @return array event => label, when, record, right, filter, channel
 */
function ws_events_catalog()
{
    static $catalog = null;

    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = array();

    if (defined('ECOMMERCE') && (ECOMMERCE === true)) {
        $catalog += array(
            'order.created'        => array('label' => lang('A new order is placed'), 'when' => lang('When a new order is placed'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.status_changed' => array('label' => lang('An order changes status'), 'when' => lang('When an order changes status'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => 'status'),
            'order.shipped'        => array('label' => lang('An order is shipped'), 'when' => lang('When an order is shipped'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.delivered'      => array('label' => lang('An order is delivered'), 'when' => lang('When an order is delivered'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.cancelled'      => array('label' => lang('An order is cancelled'), 'when' => lang('When an order is cancelled'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.return.requested' => array('label' => lang('A return is requested'), 'when' => lang('When a return is requested'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'stock.low'            => array('label' => lang('A product runs low in stock'), 'when' => lang('When a product runs low in stock'), 'record' => 'product', 'right' => 'ecommerce', 'filter' => ''),
            'order.return.approved' => array('label' => lang('A return is approved'), 'when' => lang('When a return is approved'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.packed'         => array('label' => lang('An order is packed'), 'when' => lang('When an order\'s parcel is packed and checked'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.pack_short'     => array('label' => lang('An order is packed short'), 'when' => lang('When an order\'s parcel is closed with units missing'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.return.received' => array('label' => lang('A return arrives back'), 'when' => lang('When the goods of a return arrive back'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.return.refunded' => array('label' => lang('A return is refunded'), 'when' => lang('When a return is refunded'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.withdrawal.received' => array('label' => lang('A buyer withdraws from the contract'), 'when' => lang('When a buyer withdraws from the contract'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.withdrawal.handled' => array('label' => lang('A withdrawal is handled'), 'when' => lang('When a withdrawal is handled'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.withdrawal.refused' => array('label' => lang('A withdrawal is refused'), 'when' => lang('When a withdrawal is refused'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.proof.sent'     => array('label' => lang('A proof is sent'), 'when' => lang('When a proof is sent to the buyer'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.proof.approved' => array('label' => lang('A proof is approved'), 'when' => lang('When a proof is approved'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.proof.changes_requested' => array('label' => lang('Changes are asked for in a proof'), 'when' => lang('When the buyer asks for changes in a proof'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.abandoned' => array('label' => lang('A cart is left'), 'when' => lang('When a customer leaves a cart without ordering'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.review_due' => array('label' => lang('An order is ready to be reviewed'), 'when' => lang('When the products of an order may be reviewed'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'order.product_ordered' => array('label' => lang('A product is ordered'), 'when' => lang('When an order with a product is placed, once for each product'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'marketplace.order.imported' => array('label' => lang('A marketplace order is imported'), 'when' => lang('When a marketplace order is imported'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
            'inventory.changed'    => array('label' => lang('A product\'s stock changes'), 'when' => lang('When a product\'s stock changes'), 'record' => 'product', 'right' => 'ecommerce', 'filter' => ''),
        );

        if (function_exists('pg_reviews_ready') && pg_reviews_ready()) {
            $catalog['product.review.created'] = array('label' => lang('A product review is written'), 'when' => lang('When a product review is written'), 'record' => 'product', 'right' => 'ecommerce', 'filter' => '');
        }

        if (function_exists('pg_cart_quotes_ready') && pg_cart_quotes_ready()) {
            $catalog += array(
                'cart_quote.created' => array('label' => lang('A cart quote is made'), 'when' => lang('When a cart quote is made'), 'record' => 'cart_quote', 'right' => 'ecommerce', 'filter' => ''),
                'cart_quote.ordered' => array('label' => lang('A cart quote is ordered'), 'when' => lang('When a cart quote is ordered'), 'record' => 'cart_quote', 'right' => 'ecommerce', 'filter' => ''),
            );
        }

        // A renewal is about its order; a failure, a cancellation or a skip
        // about the customer's contact (ws_events_record_of()).
        if (function_exists('pg_subscriptions_ready') && pg_subscriptions_ready()) {
            $catalog += array(
                'subscription.renewed'   => array('label' => lang('A subscription is renewed'), 'when' => lang('When a subscription is renewed'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => ''),
                'subscription.failed'    => array('label' => lang('A subscription renewal fails'), 'when' => lang('When a subscription renewal fails'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'subscription.cancelled' => array('label' => lang('A subscription is cancelled'), 'when' => lang('When a subscription is cancelled'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'subscription.skipped'   => array('label' => lang('A delivery of a subscription is skipped'), 'when' => lang('When a delivery of a subscription is skipped'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'subscription.price_changed' => array('label' => lang('A subscription\'s price changes'), 'when' => lang('When a customer is told their subscription\'s new price'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'subscription.updated' => array('label' => lang('A subscription is changed'), 'when' => lang('When a customer is told of a change to their subscription'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
            );
        }

        // A delivery problem on a parcel, about its order, narrowed to one
        // kind (includes/fn/delivery_tower_tell.php).
        if (function_exists('pg_delivery_tower_ready') && pg_delivery_tower_ready()) {
            $catalog += array(
                'shipment.problem'          => array('label' => lang('A parcel has a delivery problem'), 'when' => lang('When a delivery problem is found on a parcel'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => 'problem_kind'),
                'shipment.problem_resolved' => array('label' => lang('A parcel\'s delivery problem is settled'), 'when' => lang('When a later status settles a parcel\'s delivery problem'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => 'problem_kind'),
            );
        }

        // Customer rhythm, about the customer's contact, narrowed to one
        // stage (includes/fn/customer_rhythm_tell.php).
        if (function_exists('pg_customer_rhythm_ready') && pg_customer_rhythm_ready()) {
            $catalog += array(
                'customer.rhythm_stage_changed' => array('label' => lang('A customer moves to another rhythm stage'), 'when' => lang('When a customer moves to another rhythm stage'), 'record' => 'contact', 'right' => 'contacts', 'filter' => 'rhythm_stage'),
                'customer.reorder_due'          => array('label' => lang('A customer\'s reorder is due'), 'when' => lang('When products a customer buys again are due'), 'record' => 'contact', 'right' => 'contacts', 'filter' => 'rhythm_stage'),
            );
        }

        // Spots of a calendar event taken by a placed order.
        $catalog['calendar_event.reserved'] = array('label' => lang('A calendar event is reserved'), 'when' => lang('When an order reserves a calendar event'), 'record' => 'calendar_event', 'right' => 'calendars', 'filter' => '');

        // That reservation moved to another date or made smaller, and a day
        // closed (event_ticket_move.php, event_ticket_fewer.php,
        // calendar_day_close.php).
        $catalog['calendar_event.reservation_moved'] = array('label' => lang('A reservation is moved'), 'when' => lang('When a reservation is moved to another date'), 'record' => 'calendar_event', 'right' => 'calendars', 'filter' => '');
        $catalog['calendar_event.reservation_reduced'] = array('label' => lang('A reservation is made smaller'), 'when' => lang('When an unpaid reservation is made smaller'), 'record' => 'calendar_event', 'right' => 'calendars', 'filter' => '');
        $catalog['calendar_day.closed'] = array('label' => lang('A day is closed on the calendar'), 'when' => lang('When a day is closed on the calendar'), 'record' => '', 'right' => 'calendars', 'filter' => '');

        // A ticket checked in at the door, about its calendar event
        // (event_check_in.php); listed once the tickets table exists.
        if (function_exists('pg_event_tickets_ready') && pg_event_tickets_ready()) {
            $catalog['ticket.checked_in'] = array('label' => lang('A ticket is checked in'), 'when' => lang('When a ticket is checked in at the door'), 'record' => 'calendar_event', 'right' => 'calendars', 'filter' => '');
        }

        // Store credit, about the customer's contact.
        if (function_exists('pg_credit_ready') && pg_credit_ready()) {
            $catalog += array(
                'credit.issued'  => array('label' => lang('Store credit is issued'), 'when' => lang('When store credit is issued'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'credit.expired' => array('label' => lang('Store credit expires'), 'when' => lang('When store credit expires with money left'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
                'credit.expiring' => array('label' => lang('Store credit ends soon'), 'when' => lang('When store credit is about to end with money left'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => ''),
            );
        }

        // Access to a private folder that a purchase gave, about the order
        // that gave it.
        $catalog['access.ending'] = array('label' => lang('Bought access ends soon'), 'when' => lang('When access a customer bought is about to end'), 'record' => 'order', 'right' => 'ecommerce', 'filter' => '');

        // A referral's reward, about the referrer's contact.
        if (function_exists('pg_referral_ready') && pg_referral_ready()) {
            $catalog['referral.rewarded'] = array('label' => lang('A referral is rewarded'), 'when' => lang('When a friend\'s order earns its referrer the referral reward'), 'record' => 'contact', 'right' => 'ecommerce', 'filter' => '');
        }

        // The fee of a designed form's record, narrowed to one form like a
        // submission.
        if (function_exists('pg_form_payment_ready') && pg_form_payment_ready()) {
            $catalog['form.paid'] = array('label' => lang('A form\'s fee is paid'), 'when' => lang('When a form\'s fee is paid'), 'record' => 'form', 'right' => 'forms', 'filter' => 'page');
        }

        // Application programmes, about the entry's submission, narrowed to
        // one form like a submission.
        if (function_exists('pg_application_program_ready') && pg_application_program_ready()) {
            $catalog += array(
                'application.scored'  => array('label' => lang('An application is scored'), 'when' => lang('When a reviewer sends their scores on an application'), 'record' => 'form', 'right' => 'forms', 'filter' => 'page'),
                'application.decided' => array('label' => lang('An application is decided'), 'when' => lang('When an application is accepted, rejected, waitlisted or declined'), 'record' => 'form', 'right' => 'forms', 'filter' => 'page'),
            );
        }
    }

    $catalog += array(
        'customer.created' => array('label' => lang('A new contact is added'), 'when' => lang('When a new contact is added'), 'record' => 'contact', 'right' => 'contacts', 'filter' => ''),
        'customer.updated' => array('label' => lang('A contact is changed'), 'when' => lang('When a contact is changed'), 'record' => 'contact', 'right' => 'contacts', 'filter' => ''),
        'form.submitted'   => array('label' => lang('A form is submitted'), 'when' => lang('When a form is submitted'), 'record' => 'form', 'right' => 'forms', 'filter' => 'page'),
        'contact_group.joined' => array('label' => lang('A contact joins a contact group'), 'when' => lang('When a contact joins a contact group'), 'record' => 'contact', 'right' => 'contacts', 'filter' => 'group'),
        'customer.consent_changed' => array('label' => lang('A contact\'s consent changes'), 'when' => lang('When a contact gives or withdraws a consent'), 'record' => 'contact', 'right' => 'contacts', 'filter' => ''),
        'mail.bounced'     => array('label' => lang('An e-mail bounces'), 'when' => lang('When an e-mail to an address bounces'), 'record' => 'contact', 'right' => 'contacts', 'filter' => ''),
        // A customer's message to the site's WhatsApp number, about the
        // contact of its number (pg_whatsapp_received_event()).
        'whatsapp.received' => array('label' => lang('A WhatsApp message arrived'), 'when' => lang('When a customer writes to the site\'s WhatsApp number'), 'record' => 'contact', 'right' => 'contacts', 'filter' => ''),
        'campaign.sent'    => array('label' => lang('A campaign is sent'), 'when' => lang('When an e-mail campaign finishes sending or an SMS campaign is queued'), 'record' => '', 'right' => 'emails', 'filter' => ''),
        'user.created'     => array('label' => lang('A user account is made'), 'when' => lang('When a user account is made through the API'), 'record' => 'user_account', 'right' => 'users', 'filter' => ''),
        // A page: checked against the pages the creator's tag resolves
        // (ws_events_creator_sees()).
        'page.created'     => array('label' => lang('A page is made'), 'when' => lang('When a page is made'), 'record' => 'page', 'right' => 'member', 'filter' => ''),
        'page.updated'     => array('label' => lang('A page is changed'), 'when' => lang('When a page is changed'), 'record' => 'page', 'right' => 'member', 'filter' => ''),
    );

    // A member completed a course, about the member's contact
    // (pg_course_mark_done()); listed once the courses tables exist.
    if (function_exists('pg_course_ready') && pg_course_ready()) {
        $catalog['course.completed'] = array('label' => lang('A course is completed'), 'when' => lang('When a member completes a course'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
    }

    // Content review: a page or a collection record whose review date has
    // passed, checked against the items its creator may edit
    // (ws_events_creator_sees()). The record is the page, or the record as a
    // form (ws_events_record_of()).
    if (function_exists('pg_content_review_ready') && pg_content_review_ready()) {
        $catalog['content.review_due'] = array('label' => lang('A page or record is due for review'), 'when' => lang('When a page or collection record passes its review date'), 'record' => 'page', 'right' => 'member', 'filter' => '');
    }

    // A guest's answer on a prototype share link, about its draft page
    // (includes/fn/prototype_events.php), for administrators and designers;
    // listed once the comments and the verdicts tables exist.
    if (function_exists('pg_proto_comments_ready') && pg_proto_comments_ready()) {
        $catalog['prototype.commented'] = array('label' => lang('A guest comments on a prototype'), 'when' => lang('When a guest comments on a prototype share link'), 'record' => 'page', 'right' => 'designs', 'filter' => '');
    }

    if (function_exists('pg_proto_approval_ready') && pg_proto_approval_ready()) {
        $catalog['prototype.approved'] = array('label' => lang('A prototype page is approved'), 'when' => lang('When a guest approves a page of a prototype share link'), 'record' => 'page', 'right' => 'designs', 'filter' => '');
        $catalog['prototype.changes_requested'] = array('label' => lang('Changes are requested on a prototype'), 'when' => lang('When a guest requests changes on a page of a prototype share link'), 'record' => 'page', 'right' => 'designs', 'filter' => '');
    }

    // A contact turned hot, and a hot contact back on the site, about the
    // contact (includes/fn/lead_tell.php); listed once the scores table
    // exists.
    if (function_exists('pg_lead_ready') && pg_lead_ready() && pg_schema_has('contact_scores', 'returned_at')) {
        $catalog['customer.hot'] = array('label' => lang('A contact becomes hot'), 'when' => lang('When a contact\'s interest score reaches the hot threshold'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['customer.returned'] = array('label' => lang('A hot contact comes back'), 'when' => lang('When a hot contact starts a new visit'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
    }

    // The affiliate program's application and approval, about the contact
    // (includes/fn/contacts.php); listed while the program is on.
    if (defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM) {
        $catalog['affiliate.applied'] = array('label' => lang('An affiliate applies'), 'when' => lang('When an application for the affiliate program waits for approval'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['affiliate.approved'] = array('label' => lang('An affiliate is approved'), 'when' => lang('When a contact is approved as an affiliate'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
    }

    // A satisfaction survey's answer, and a low one, about the person's
    // contact (includes/fn/feedback_followup.php); listed once the survey
    // tables exist.
    if (function_exists('pg_feedback_sends_ready') && pg_feedback_sends_ready()) {
        $catalog['feedback.received'] = array('label' => lang('A survey is answered'), 'when' => lang('When a person answers a satisfaction survey'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['feedback.detractor'] = array('label' => lang('A survey gets a low score'), 'when' => lang('When a satisfaction survey answer is a low score'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
    }

    // Volunteer shifts (includes/fn/volunteer_events.php), about the
    // volunteer's contact; a short shift has no record. Listed once the
    // volunteer tables exist.
    if (function_exists('pg_volunteer_ready') && pg_volunteer_ready()) {
        $catalog['volunteer.applied'] = array('label' => lang('A volunteer applies'), 'when' => lang('When a volunteer programme\'s form brings a new application'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['volunteer.approved'] = array('label' => lang('A volunteer is approved'), 'when' => lang('When a volunteer\'s application is approved'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['shift.signed_up'] = array('label' => lang('A volunteer takes a shift'), 'when' => lang('When a volunteer signs up for a shift, moves up from the waitlist or takes an offered place'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['shift.unfilled'] = array('label' => lang('A shift is short of volunteers'), 'when' => lang('When a shift still short of volunteers gets its first call'), 'record' => '', 'right' => 'contacts', 'filter' => '');
        $catalog['volunteer.checked_in'] = array('label' => lang('A volunteer checks in'), 'when' => lang('When a volunteer checks in on a shift'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
        $catalog['volunteer.hours_approved'] = array('label' => lang('A volunteer\'s hours are approved'), 'when' => lang('When a coordinator approves a volunteer\'s hours'), 'record' => 'contact', 'right' => 'contacts', 'filter' => '');
    }

    // The ERP's: invoices, receipts and payments, incoming e-documents and
    // sales quotes, for the ERP's readers (a receipt for its cash right).
    if (defined('ERP_ENABLED') && ERP_ENABLED) {
        $catalog += array(
            'erp.invoice.created'      => array('label' => lang('An invoice is issued'), 'when' => lang('When an ERP invoice is issued'), 'record' => 'invoice', 'right' => 'erp', 'filter' => ''),
            'erp.invoice.paid'         => array('label' => lang('An invoice is paid in full'), 'when' => lang('When an ERP invoice is paid in full'), 'record' => 'invoice', 'right' => 'erp', 'filter' => ''),
            'erp.invoice.overdue'      => array('label' => lang('An invoice becomes overdue'), 'when' => lang('When the overdue reminders first list a sales invoice'), 'record' => 'invoice', 'right' => 'erp', 'filter' => ''),
            'erp.invoice.edoc_changed' => array('label' => lang('An invoice\'s e-document is answered'), 'when' => lang('When an invoice\'s e-document status changes'), 'record' => 'invoice', 'right' => 'erp', 'filter' => ''),
            'erp.receipt.created'      => array('label' => lang('A receipt or payment is recorded'), 'when' => lang('When a receipt or payment is recorded in the ERP'), 'record' => 'receipt', 'right' => 'erp_cash', 'filter' => ''),
            'erp.edoc.received'        => array('label' => lang('An e-document is received'), 'when' => lang('When an incoming e-document is read from the provider'), 'record' => 'edoc', 'right' => 'erp', 'filter' => ''),
            'erp.quote.accepted'       => array('label' => lang('A sales quote is accepted'), 'when' => lang('When a sales quote is accepted'), 'record' => 'erp_quote', 'right' => 'erp', 'filter' => ''),
            'erp.quote.rejected'       => array('label' => lang('A sales quote is rejected'), 'when' => lang('When a sales quote is rejected'), 'record' => 'erp_quote', 'right' => 'erp', 'filter' => ''),
            'erp.quote.change_requested' => array('label' => lang('A change of a sales quote is asked for'), 'when' => lang('When a customer asks for a change of a sales quote through its link'), 'record' => 'erp_quote', 'right' => 'erp', 'filter' => ''),
        );
    }

    // The staff agenda's (pg_booking_changed()): every member may wait for
    // them; each is checked against the bookings its creator's agenda shows
    // when it comes (ws_events_creator_sees()).
    if (function_exists('pg_booking_ready') && pg_booking_ready()) {
        $catalog += array(
            'booking.created'     => array('label' => lang('A booking is made'), 'when' => lang('When a booking is made'), 'record' => 'booking', 'right' => 'member', 'filter' => ''),
            'booking.confirmed'   => array('label' => lang('A booking is confirmed'), 'when' => lang('When a booking is confirmed'), 'record' => 'booking', 'right' => 'member', 'filter' => ''),
            'booking.rescheduled' => array('label' => lang('A booking is moved'), 'when' => lang('When a booking is moved to another time or staff member'), 'record' => 'booking', 'right' => 'member', 'filter' => ''),
            'booking.cancelled'   => array('label' => lang('A booking is cancelled'), 'when' => lang('When a booking is cancelled'), 'record' => 'booking', 'right' => 'member', 'filter' => ''),
            'booking.completed'   => array('label' => lang('A booking is done'), 'when' => lang('When staff mark a booking done'), 'record' => 'booking', 'right' => 'member', 'filter' => ''),
        );
    }

    // The walk-in queue's (pg_waiting_event_payload()): every member may wait
    // for them; each is checked against the places whose desks its creator
    // reaches when it comes (ws_events_creator_sees()). About the person's
    // contact when the number has one.
    if (function_exists('pg_waiting_ready') && pg_waiting_ready()) {
        $catalog += array(
            'queue.joined'  => array('label' => lang('A queue number is taken'), 'when' => lang('When a walk-in queue number is taken'), 'record' => 'contact', 'right' => 'member', 'filter' => ''),
            'queue.called'  => array('label' => lang('A queue number is called'), 'when' => lang('When a walk-in queue number is called to a desk'), 'record' => 'contact', 'right' => 'member', 'filter' => ''),
            'queue.served'  => array('label' => lang('A queue number is served'), 'when' => lang('When a walk-in queue number is finished at its desk'), 'record' => 'contact', 'right' => 'member', 'filter' => ''),
            'queue.no_show' => array('label' => lang('A queue number is not here'), 'when' => lang('When a called walk-in queue number is marked Not here'), 'record' => 'contact', 'right' => 'member', 'filter' => ''),
        );
    }

    // The workspace's own: every member of the staff may wait for them, and
    // each event is checked against what its creator may read when it comes.
    $catalog += array(
        'workspace.task.completed'      => array('label' => lang('A task is completed'), 'when' => lang('When a task is completed'), 'record' => 'task', 'right' => 'member', 'filter' => '', 'channel' => true),
        'workspace.task.status_changed' => array('label' => lang('A task changes status'), 'when' => lang('When a task changes status'), 'record' => 'task', 'right' => 'member', 'filter' => 'task_status', 'channel' => true),
        'workspace.task.overdue'        => array('label' => lang('A task becomes overdue'), 'when' => lang('When a task becomes overdue'), 'record' => 'task', 'right' => 'member', 'filter' => '', 'channel' => true),
    );

    // A task put in another column of its channel's board, narrowed to the
    // column it comes to (channel_stages.php); the columns are a channel's,
    // so the filter is offered once a channel is chosen.
    if (function_exists('ws_channel_stages_ready') && ws_channel_stages_ready()) {
        $catalog['workspace.task.column_changed'] = array('label' => lang('A task comes to a column'), 'when' => lang('When a task is put in another column of its board'), 'record' => 'task', 'right' => 'member', 'filter' => 'stage', 'channel' => true);
    }

    // About the parent, when the last open sub-task closes (subtasks.php).
    if (function_exists('ws_subtasks_ready') && ws_subtasks_ready()) {
        $catalog['workspace.task.subtasks_completed'] = array('label' => lang('A task\'s sub-tasks are all closed'), 'when' => lang('When the last open sub-task of a task closes'), 'record' => 'task', 'right' => 'member', 'filter' => '', 'channel' => true);
    }

    if (function_exists('ws_approvals_ready') && ws_approvals_ready()) {
        $catalog['workspace.approval.decided'] = array('label' => lang('An approval request is settled'), 'when' => lang('When an approval request is settled'), 'record' => 'approval', 'right' => 'member', 'filter' => 'outcome', 'channel' => true);
    }

    if (function_exists('ws_guests_ready') && ws_guests_ready()) {
        $catalog['workspace.guest.message'] = array('label' => lang('A guest writes'), 'when' => lang('When a guest writes'), 'record' => 'channel', 'right' => 'member', 'filter' => '', 'channel' => true);
    }

    if (function_exists('ws_mail_ready') && ws_mail_ready()) {
        // An e-mail, or a customer's WhatsApp message or SMS in a channel
        // (mail_phone.php), narrowed by how it came.
        $catalog['workspace.mail.received'] = array('label' => lang('An e-mail or message is received'), 'when' => lang('When an e-mail or message is received'), 'record' => 'channel', 'right' => 'member', 'filter' => 'transport', 'channel' => true);
    }

    // A run of another flow that failed: checked against the runs the
    // creator reads (ws_events_creator_sees()); a flow never starts on its
    // own failure (ws_events_own_failure()).
    if (function_exists('ws_flows_ready') && ws_flows_ready()) {
        $catalog['workspace.flow.run.failed'] = array('label' => lang('A flow run fails'), 'when' => lang('When a run of a flow fails'), 'record' => 'channel', 'right' => 'member', 'filter' => '', 'channel' => true);
    }

    return $catalog;
}

/**
 * The workspace's own events a scheduled action can start on, the ones
 * ws_event() keeps.
 *
 * @return string[]
 */
function ws_events_own()
{
    return array(
        'workspace.task.completed',
        'workspace.task.status_changed',
        'workspace.task.overdue',
        'workspace.task.subtasks_completed',
        'workspace.task.column_changed',
        'workspace.approval.decided',
        'workspace.guest.message',
        'workspace.mail.received',
        'workspace.flow.run.failed',
        'workspace.wtable.row.created',
        'workspace.wtable.row.updated',
        'workspace.wtable.row.deleted',
        'workspace.flow.mentioned',
    );
}

/**
 * Is this one of the workspace's own events?
 *
 * @param string $event
 * @return bool
 */
function ws_events_is_own($event)
{
    return in_array((string) $event, ws_events_own(), true);
}

/**
 * Is the event the failure of the very flow a rule would start? A flow never
 * starts on its own failure: a run that fails again would start the next.
 * Pure.
 *
 * @param string $event
 * @param array  $payload
 * @param int    $flow_id the flow the waiting rule starts, 0 for a plain scheduled action
 * @return bool
 */
function ws_events_own_failure($event, $payload, $flow_id)
{
    return ((string) $event === 'workspace.flow.run.failed') && ((int) $flow_id > 0)
        && ((int) (((array) $payload)['flow_id'] ?? 0) === (int) $flow_id);
}

/**
 * Is the event a contact a flow's own contact group box put into a group,
 * heard by that same flow? A flow started by contact_group.joined never
 * starts again from its own add: it would add, start, add again. The flow
 * that added is kept in the payload's _flow (pg_announce_contact_group_members()).
 * Pure.
 *
 * @param string $event
 * @param int    $added_by the flow whose run added the contact, 0 for none
 * @param int    $flow_id  the flow the waiting rule starts, 0 for a plain scheduled action
 * @return bool
 */
function ws_events_own_group_add($event, $added_by, $flow_id)
{
    return ((string) $event === 'contact_group.joined') && ((int) $flow_id > 0) && ((int) $added_by === (int) $flow_id);
}

/**
 * Is this event checked against what the creator of a scheduled action may
 * read before it starts their action? The workspace's own events, and those
 * a member may wait for while only some may see what each is about
 * (ws_events_creator_sees()): the staff agenda's bookings, the pages, the
 * walk-in queue's numbers, the guests' answers on prototypes and the items
 * due for review.
 *
 * @param string $event
 * @return bool
 */
function ws_events_checks_creator($event)
{
    $event = (string) $event;

    if (ws_events_is_own($event) || ($event === 'content.review_due')) {
        return true;
    }

    foreach (array('booking.', 'page.', 'queue.', 'prototype.') as $prefix) {
        if (strpos($event, $prefix) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * The customer rhythm stages a rule of customer.rhythm_stage_changed and
 * customer.reorder_due may be narrowed to (pg_customer_rhythm_stage_codes()).
 *
 * @return array stage => label
 */
function ws_events_rhythm_stages()
{
    return array(
        'regular'  => lang('Regular'),
        'due'      => lang('Due to reorder'),
        'late'     => lang('Late'),
        'slipping' => lang('Slipping away'),
        'lost'     => lang('Lost'),
        'won_back' => lang('Won back'),
    );
}

/**
 * How an approval request can end, for the filter of its rule and for
 * {{record_status}}.
 *
 * @return array outcome => label
 */
function ws_events_approval_outcomes()
{
    return array(
        'approved'  => lang('Approved'),
        'rejected'  => lang('Rejected'),
        'expired'   => lang('Expired'),
        'withdrawn' => lang('Closed without a decision'),
    );
}

/**
 * The chain depth an event caused right now stands at. A scheduled action's
 * run says its own depth as it starts (ws_scheduled_execute()) and -1 as it
 * ends; what it does in between - a task it closes, a request it settles -
 * starts the actions waiting for that event one step further down the same
 * chain. Outside a run it is 0, the head of a chain.
 *
 * @param int|null $run_depth the depth of the run starting, -1 when it ends, null to read
 * @return int
 */
function ws_event_depth($run_depth = null)
{
    static $depth = 0;

    if ($run_depth !== null) {
        $depth = ((int) $run_depth < 0) ? 0 : (int) $run_depth + 1;
    }

    return $depth;
}

/**
 * The workspace's own events some active scheduled action, or a box of a
 * flow's run, waits for. Read once a request, with one look at the actions'
 * rules and one at the waiting boxes (flow_runs.php); a box that starts
 * waiting drops what was read ($forget), so the next call reads again.
 *
 * @param bool $forget drop what this request read
 * @return string[]
 */
function ws_events_awaited($forget = false)
{
    static $awaited = null;

    if ($forget) {
        $awaited = null;

        return array();
    }

    if ($awaited !== null) {
        return $awaited;
    }

    $awaited = array();

    if (function_exists('ws_scheduled_join_ready') && ws_scheduled_join_ready()) {
        foreach ((array) db_items("SELECT rules FROM ws_scheduled_actions WHERE status = 'active'" . ws_scheduled_actions_only() . " AND rules LIKE '%workspace.%'") as $row) {
            foreach ((array) json_decode((string) $row['rules'], true) as $rule) {
                if (is_array($rule) && in_array(($rule['type'] ?? ''), array('event', 'row', 'mention'), true) && ws_events_is_own($rule['event'] ?? '')) {
                    $awaited[] = (string) $rule['event'];
                }
            }
        }
    }

    if (function_exists('ws_flow_waits_awaited')) {
        foreach (ws_flow_waits_awaited() as $event) {
            if (ws_events_is_own($event)) {
                $awaited[] = $event;
            }
        }
    }

    return $awaited = array_values(array_unique($awaited));
}

/**
 * Something that happened in the workspace, kept for the scheduled actions
 * and the boxes of flows' runs that wait for it: one row in ws_events_in,
 * worked off by the next run like the site's events. Nothing is kept when no
 * active action and no waiting box waits for this event, or when the event
 * is not one of the workspace's own (ws_events_own()).
 * The webhooks hear about the workspace through pg_announce(), on their own
 * terms; this is for the site's own scheduled actions and flows only.
 *
 * @param string $event
 * @param array  $payload channel_id, and the id of the task, the request or the message
 * @return bool whether it was kept
 */
function ws_event($event, $payload = array())
{
    $event = (string) $event;

    if (!ws_events_is_own($event) || !ws_events_ready() || !in_array($event, ws_events_awaited(), true)) {
        return false;
    }

    // Nothing waits on a direct message: only its two people hear of it.
    if (function_exists('ws_direct_event_quiet') && ws_direct_event_quiet($event, (array) $payload)) {
        return false;
    }

    $payload = (array) $payload;
    $depth = ws_event_depth();

    if ($depth > 0) {
        $payload['_depth'] = $depth;
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

    db("INSERT INTO ws_events_in (event, payload, created_at, taken_at)
        VALUES ('" . e($event) . "', '" . e(($json === false) ? '{}' : $json) . "', UNIX_TIMESTAMP(), 0)");

    return true;
}

/**
 * Whether a person hears of a guest's answer on a prototype: a member of the
 * team who is an administrator or a designer (the Share prototype dialog's
 * people). Pure.
 *
 * @param array $viewer ws_viewer()
 * @return bool
 */
function ws_events_prototype_sees($viewer)
{
    return is_array($viewer) && !empty($viewer['member']) && ((int) ($viewer['role'] ?? 3) <= 1);
}

/**
 * May the creator of a scheduled action read what one of the workspace's
 * own events is about: the task, or the channel of the request or of the
 * guest's message; for a booking's event, the booking? Asked before the
 * event starts their action.
 *
 * @param int    $user_id
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function ws_events_creator_sees($user_id, $event, $payload)
{
    static $viewers = array();

    $user_id = (int) $user_id;

    if (!array_key_exists($user_id, $viewers)) {
        $viewers[$user_id] = function_exists('ws_change_viewer_for_id') ? ws_change_viewer_for_id($user_id) : null;
    }

    $viewer = $viewers[$user_id];

    if (!is_array($viewer) || empty($viewer['member'])) {
        return false;
    }

    // A booking: on the creator's agenda (roles 0-2 every one, a role-3
    // staff member their own), as edit_booking.php opens it.
    if (strpos((string) $event, 'booking.') === 0) {
        if (!function_exists('pg_booking_ready') || !pg_booking_ready()) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
        $staff_id = db_value("SELECT staff_id FROM bookings WHERE id = '" . (int) ($payload['id'] ?? 0) . "'");

        return ($staff_id !== null)
            && pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope(array('id' => $user_id, 'role' => (int) ($viewer['role'] ?? 3))), (int) $staff_id);
    }

    // A queue number: at a place whose desks the creator reaches (roles 0-2
    // every place, a role-3 user the places whose staff list names them).
    if (strpos((string) $event, 'queue.') === 0) {
        if (!function_exists('pg_waiting_ready') || !pg_waiting_ready()) {
            return false;
        }

        return pg_waiting_desk_scope_allows(pg_waiting_user_desk_scope(array('id' => $user_id, 'role' => (int) ($viewer['role'] ?? 3))), (int) ($payload['place_id'] ?? 0));
    }

    // A page: the creator's tag of it resolves (the folders they reach).
    if (strpos((string) $event, 'page.') === 0) {
        $id = (int) ($payload['id'] ?? 0);
        $ref = ($id > 0) ? (ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => 'page', 'id' => $id)))['page:' . $id] ?? null) : null;

        return is_array($ref) && !empty($ref['known']);
    }

    // A guest's answer on a prototype: the creator an administrator or a
    // designer (ws_events_prototype_sees()).
    if (strpos((string) $event, 'prototype.') === 0) {
        return ws_events_prototype_sees($viewer);
    }

    // An item due for review: one the creator may edit, by content
    // review's own rule (the people who may be its person).
    if ((string) $event === 'content.review_due') {
        if (!function_exists('pg_content_review_user_may_edit')) {
            return false;
        }

        $kind = (($payload['kind'] ?? '') === 'record') ? 'record' : 'page';

        return pg_content_review_user_may_edit($user_id, $kind, pg_content_review_item_facts($kind, (int) ($payload['id'] ?? 0)));
    }

    if (strpos((string) $event, 'workspace.task.') === 0) {
        $task = ws_task((int) ($payload['id'] ?? 0));

        return $task && ws_can_see_task($viewer, $task);
    }

    // A failed run: one the creator reads (ws_flow_run_access()), whatever
    // its channel; a run of no channel is read by the flow's own people.
    if ((string) $event === 'workspace.flow.run.failed') {
        if (!function_exists('ws_flow_run_access')) {
            return false;
        }

        $run = ws_flow_run((int) ($payload['run_id'] ?? 0));

        return $run && (ws_flow_run_access($viewer, ws_flow((int) $run['flow_id']), $run) !== '');
    }

    // A row of a workflow table: the table read, its owner on the team
    // (ws_wtable_flow_gate()).
    if (strpos((string) $event, 'workspace.wtable.') === 0) {
        return function_exists('ws_wtable_flow_check') && (ws_wtable_flow_check($viewer, (int) ($payload['table_id'] ?? 0), 'view') === '');
    }

    $channel = ws_channel((int) ($payload['channel_id'] ?? 0));

    return $channel && ws_can_read_channel($viewer, $channel);
}

/**
 * The channels a rule of the workspace's own events may be narrowed to, for
 * this person: the public ones, and the private channels and guests' rooms
 * they are in. Never a discussion.
 *
 * @param array $viewer
 * @return array[] [id, name as the list shows it]
 */
function ws_events_channels($viewer)
{
    $out = array();

    foreach ((array) db_items("SELECT c.id, c.name, c.kind
        FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.archived_at = 0 AND c.kind IN ('public', 'private', 'guest') AND (c.kind = 'public' OR m.user_id IS NOT NULL)
        ORDER BY c.name
        LIMIT 300") as $row) {
        $out[] = array((int) $row['id'], (((string) $row['kind'] === 'public') ? '#' : '🔒 ') . $row['name']);
    }

    return $out;
}

/**
 * The record an event is about, as a tag names it: the kind and the id.
 * Each event carries the id under its own key (an order's id, a stock
 * warning's product_id, a submission's id, a review's item_id). A task's events are about the
 * task; a settled approval request about the task it asked about, otherwise
 * its channel; a guest's message about the guest's room.
 *
 * @param string $event
 * @param array  $payload
 * @return array type ('' for none), id
 */
function ws_events_record_of($event, $payload)
{
    $event = (string) $event;
    $payload = (array) $payload;

    if ((strpos($event, 'order.') === 0) || ($event === 'marketplace.order.imported') || (strpos($event, 'shipment.problem') === 0)) {
        return array('order', (int) ($payload['id'] ?? 0));
    }

    if (strpos($event, 'cart_quote.') === 0) {
        return array('cart_quote', (int) ($payload['id'] ?? 0));
    }

    // A renewal names its order; a failure or a cancellation the customer's
    // contact, when the subscription's account has one.
    if (strpos($event, 'subscription.') === 0) {
        if ((int) ($payload['order_id'] ?? 0) > 0) {
            return array('order', (int) $payload['order_id']);
        }

        return ((int) ($payload['customer_id'] ?? 0) > 0) ? array('contact', (int) $payload['customer_id']) : array('', 0);
    }

    // The end of bought access names the order that gave it.
    if ($event === 'access.ending') {
        return ((int) ($payload['order_id'] ?? 0) > 0) ? array('order', (int) $payload['order_id']) : array('', 0);
    }

    // A review of a product, or of a product group shown as one product.
    if ($event === 'product.review.created') {
        $item_type = (string) ($payload['item_type'] ?? '');

        return in_array($item_type, array('product', 'product_group'), true) ? array($item_type, (int) ($payload['item_id'] ?? 0)) : array('', 0);
    }

    if (strpos($event, 'workspace.task.') === 0) {
        return array('task', (int) ($payload['id'] ?? 0));
    }

    if (strpos($event, 'booking.') === 0) {
        return array('booking', (int) ($payload['id'] ?? 0));
    }

    if ($event === 'workspace.approval.decided') {
        return (((string) ($payload['record_type'] ?? '') === 'task') && ((int) ($payload['record_id'] ?? 0) > 0))
            ? array('task', (int) $payload['record_id'])
            : array('channel', (int) ($payload['channel_id'] ?? 0));
    }

    if (($event === 'workspace.guest.message') || ($event === 'workspace.mail.received') || ($event === 'workspace.flow.mentioned')) {
        return array('channel', (int) ($payload['channel_id'] ?? 0));
    }

    // A failed run: the channel it ran in, none for a flow with no home.
    if ($event === 'workspace.flow.run.failed') {
        return ((int) ($payload['channel_id'] ?? 0) > 0) ? array('channel', (int) $payload['channel_id']) : array('', 0);
    }

    // A bounce: the contact of its address (pg_event_workspace_payload());
    // store credit and a referral's reward: the customer's contact.
    if (($event === 'mail.bounced') || (strpos($event, 'credit.') === 0) || ($event === 'referral.rewarded')) {
        $contact_id = (int) ($payload[($event === 'mail.bounced') ? 'contact_id' : 'customer_id'] ?? 0);

        return ($contact_id > 0) ? array('contact', $contact_id) : array('', 0);
    }

    // The ERP's: the invoice, the receipt, the inbox's e-document or the
    // sales quote, each by its id.
    $erp = array('erp.invoice.' => 'invoice', 'erp.receipt.' => 'receipt', 'erp.edoc.' => 'edoc', 'erp.quote.' => 'erp_quote');

    foreach ($erp as $prefix => $kind) {
        if (strpos($event, $prefix) === 0) {
            return array($kind, (int) ($payload['id'] ?? 0));
        }
    }

    switch ($event) {
        case 'user.created':
            return array('user_account', (int) ($payload['id'] ?? 0));

        case 'page.created':
        case 'page.updated':
            return array('page', (int) ($payload['id'] ?? 0));

        // A page, or a record as the form it is.
        case 'content.review_due':
            return array((($payload['kind'] ?? '') === 'record') ? 'form' : 'page', (int) ($payload['id'] ?? 0));

        // A guest's answer on a prototype: its draft page.
        case 'prototype.approved':
        case 'prototype.changes_requested':
        case 'prototype.commented':
            return array('page', (int) ($payload['page_id'] ?? 0));

        case 'calendar_event.reserved':
        case 'calendar_event.reservation_moved':
        case 'calendar_event.reservation_reduced':
            return array('calendar_event', (int) ($payload['id'] ?? 0));

        case 'ticket.checked_in':
            return array('calendar_event', (int) ($payload['calendar_event_id'] ?? 0));

        case 'customer.consent_changed':
        case 'customer.rhythm_stage_changed':
        case 'customer.reorder_due':
        case 'customer.hot':
        case 'customer.returned':
            return array('contact', (int) ($payload['id'] ?? 0));

        // A WhatsApp message: the contact of its number, none for a number
        // no contact has; a queue number likewise. A course completed: the member's contact. A
        // survey's answer: the person's contact.
        case 'whatsapp.received':
        case 'queue.joined':
        case 'queue.called':
        case 'queue.served':
        case 'queue.no_show':
        case 'course.completed':
        case 'feedback.received':
        case 'feedback.detractor':
        case 'volunteer.applied':
        case 'volunteer.approved':
        case 'shift.signed_up':
        case 'volunteer.checked_in':
        case 'volunteer.hours_approved':
            return ((int) ($payload['contact_id'] ?? 0) > 0) ? array('contact', (int) $payload['contact_id']) : array('', 0);

        case 'stock.low':
        case 'inventory.changed':
        case 'product.updated':
            return array('product', (int) ($payload['product_id'] ?? ($payload['id'] ?? 0)));

        case 'customer.created':
        case 'customer.updated':
        case 'contact_group.joined':
        case 'affiliate.applied':
        case 'affiliate.approved':
            return array('contact', (int) ($payload['id'] ?? 0));

        case 'form.submitted':
        case 'form.paid':
        case 'application.scored':
        case 'application.decided':
            return array('form', (int) ($payload['id'] ?? 0));
    }

    return array('', 0);
}

/**
 * Is this event written into the channels that watch its record? An order
 * placed, moved to another status, shipped, delivered or cancelled, a changed
 * contact, a changed product and a product low in stock. A submitted form is
 * not: nobody can have tagged it before it existed. A return requested
 * (order.return.requested) is not either: it only starts scheduled actions,
 * and ws_watch_line() has no line for it.
 *
 * @param string $event
 * @return bool
 */
function ws_events_watched($event)
{
    return in_array((string) $event, array(
        'order.created', 'order.status_changed', 'order.shipped', 'order.delivered', 'order.cancelled',
        'customer.updated', 'product.updated', 'stock.low',
    ), true);
}

/**
 * Does an event rule of a scheduled action match this event? The event
 * itself, and its filters when it has them: the form (the page the form is
 * on), the status the order or the task moved to or how the approval request
 * ended (status; for a contact joining a group, the group's id), and the
 * channel the workspace's event happened in. A row
 * rule (a flow's row box) matches a row of its table, and a change only
 * when it wrote the rule's column, if it names one; a mention rule (a
 * flow's mention box) a message of its channel.
 *
 * @param array  $rule    type event: event, page_id, status, channel_id, days_before; type row: event, table_id, column_id; type mention: event, channel_id
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function ws_events_rule_matches($rule, $event, $payload)
{
    if (!is_array($rule) || !in_array(($rule['type'] ?? ''), array('event', 'row', 'mention'), true) || ((string) ($rule['event'] ?? '') !== (string) $event)) {
        return false;
    }

    $payload = (array) $payload;

    if (ws_events_untracked($payload) && empty($rule['untracked'])) {
        return false;
    }

    // The flow does the e-mail profile's work, and the profile sends nothing
    // for a shipment recorded with the e-mail kept back.
    if (((int) ($rule['profile_id'] ?? 0) > 0) && ws_events_untold($payload)) {
        return false;
    }

    if ($rule['type'] === 'row') {
        return function_exists('ws_flow_row_rule_matches') && ws_flow_row_rule_matches($rule, $payload);
    }

    if ($rule['type'] === 'mention') {
        return function_exists('ws_flow_mention_rule_matches') && ws_flow_mention_rule_matches($rule, $payload);
    }

    // Each number of days is told of on its own, and a box hears its own.
    if (ws_flow_event_takes_days($event) && ((int) ($payload['days_before'] ?? 0) !== pg_event_days_before($rule['days_before'] ?? null))) {
        return false;
    }

    if (((string) ($rule['status'] ?? '') !== '') && (ws_events_filter_value($event, $payload) !== (string) $rule['status'])) {
        return false;
    }

    if (((int) ($rule['page_id'] ?? 0) > 0) && ((int) ($payload['form_id'] ?? 0) !== (int) $rule['page_id'])) {
        return false;
    }

    if (((int) ($rule['channel_id'] ?? 0) > 0) && ((int) ($payload['channel_id'] ?? 0) !== (int) $rule['channel_id'])) {
        return false;
    }

    return true;
}

/**
 * Is it an address marked shipped with no new tracking number, which
 * update_order() records beside the order.shipped of a number? It starts
 * only the rules that ask for it (untracked) and is told to nobody else: no
 * waiting box, no leave rule, no channel. Pure.
 *
 * @param array $payload
 * @return bool
 */
function ws_events_untracked($payload)
{
    return !empty(((array) $payload)['untracked']);
}

/**
 * Is it a shipment recorded with the customer's e-mail kept back
 * (pg_order_ship_untold())? Everybody hears it but a flow an e-mail campaign
 * profile became. Pure.
 *
 * @param array $payload
 * @return bool
 */
function ws_events_untold($payload)
{
    return !empty(((array) $payload)['untold']);
}

/**
 * The value of an event a rule's status filter is laid against: the group a
 * contact joined (the rule keeps the group's id there, as the flow's event
 * box writes every list filter into status), else the status the payload
 * names.
 *
 * @param string $event
 * @param array  $payload
 * @return string
 */
function ws_events_filter_value($event, $payload)
{
    $payload = (array) $payload;

    if ((string) $event === 'contact_group.joined') {
        return (string) (int) ($payload['group_id'] ?? 0);
    }

    // A delivery problem's kind.
    if (strpos((string) $event, 'shipment.problem') === 0) {
        return (string) ($payload['kind'] ?? '');
    }

    // The column a task comes to, by its id.
    if ((string) $event === 'workspace.task.column_changed') {
        return (string) (int) ($payload['stage_id'] ?? 0);
    }

    // A customer's rhythm stage.
    if (((string) $event === 'customer.rhythm_stage_changed') || ((string) $event === 'customer.reorder_due')) {
        return (string) ($payload['stage'] ?? '');
    }

    // How a conversation's message came; one kept before the transport was
    // carried is an e-mail.
    if ((string) $event === 'workspace.mail.received') {
        return ((string) ($payload['transport'] ?? '') !== '') ? (string) $payload['transport'] : 'email';
    }

    return (string) ($payload['status'] ?? '');
}

/**
 * The contact groups a rule of contact_group.joined may be narrowed to: the
 * id as text (the rule's status) and the name, a group filled by rules
 * labelled so. Pure; ws_events_contact_groups() reads the rows.
 *
 * @param array $rows id, name, kind
 * @return array id => label
 */
function ws_events_contact_group_labels($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || ((int) ($row['id'] ?? 0) <= 0)) {
            continue;
        }

        $name = (string) ($row['name'] ?? '');
        $out[(string) (int) $row['id']] = ((string) ($row['kind'] ?? '') === 'dynamic')
            ? lang(array('string' => '{var:1} (filled by rules)', 'vars' => $name))
            : $name;
    }

    return $out;
}

/**
 * The site's contact groups, for the filter of a contact_group.joined rule.
 *
 * @return array id => label
 */
function ws_events_contact_groups()
{
    $kind = function_exists('pg_schema_has') && pg_schema_has('contact_groups', 'kind');

    return ws_events_contact_group_labels(db_items("SELECT id, name" . ($kind ? ", kind" : "") . " FROM contact_groups ORDER BY name LIMIT 300"));
}

/**
 * The statuses an order moves between, with their names.
 *
 * @return array status => label
 */
function ws_events_order_statuses()
{
    return array(
        'incomplete' => lang('Incomplete'),
        'complete'   => lang('Complete'),
        'exported'   => lang('Exported'),
        'cancelled'  => lang('Cancelled'),
    );
}

/**
 * The forms of the site, for the filter of a form rule: the page each is on,
 * and its name.
 *
 * @return array page id => name
 */
function ws_events_forms()
{
    $out = array();

    foreach ((array) db_items("SELECT c.page_id, c.form_name, p.page_name
        FROM custom_form_pages c
        INNER JOIN page p ON p.page_id = c.page_id
        ORDER BY c.form_name, p.page_name
        LIMIT 300") as $row) {
        $name = ((string) $row['form_name'] !== '') ? (string) $row['form_name'] : pg_row_own_name((string) $row['page_name'], $row['page_id']);
        $out[(int) $row['page_id']] = $name;
    }

    return $out;
}

/**
 * Is there an event the run has not taken yet? One indexed read, for
 * ws_scheduled_due() to start a run.
 *
 * @return bool
 */
function ws_events_due()
{
    return ws_events_ready() && (bool) db_value("SELECT id FROM ws_events_in WHERE taken_at = 0 LIMIT 1");
}

/**
 * Works off the events the run has not taken yet, oldest first: each is
 * claimed (a conditional UPDATE, so two runs that meet do not both take it),
 * the scheduled actions waiting for it are queued, the boxes of flows' runs
 * waiting for it are woken and the channels watching its record are told.
 * The rows taken more than WS_EVENTS_KEEP ago are swept.
 *
 * @param int $limit
 * @return int how many events were taken
 */
function ws_events_process($limit = WS_EVENTS_BATCH)
{
    if (!ws_events_ready()) {
        return 0;
    }

    $now = time();

    db("DELETE FROM ws_events_in WHERE taken_at > 0 AND taken_at < '" . ($now - WS_EVENTS_KEEP) . "' LIMIT 1000");

    $rows = (array) db_items("SELECT * FROM ws_events_in WHERE taken_at = 0 ORDER BY id LIMIT " . max(1, (int) $limit));
    $taken = 0;

    foreach ($rows as $row) {
        db("UPDATE ws_events_in SET taken_at = '" . time() . "' WHERE id = '" . (int) $row['id'] . "' AND taken_at = 0");

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $taken++;
        $payload = json_decode((string) $row['payload'], true);
        $payload = is_array($payload) ? $payload : array();

        ws_events_start((int) $row['id'], (string) $row['event'], $payload);

        if (ws_events_untracked($payload)) {
            continue;
        }

        // The boxes of the flows' runs waiting for it (flow_runs.php).
        if (function_exists('ws_flow_wake')) {
            ws_flow_wake((string) $row['event'], $payload);
        }

        // The runs it takes out of their flows (flow_leave.php).
        if (function_exists('ws_flow_leave')) {
            ws_flow_leave((string) $row['event'], $payload);
        }

        // A line in the channels watching its record: the Workspace's, so
        // not while it is switched off and only flows hear the site.
        if (ws_enabled() && ws_watch_ready()) {
            ws_watch_write((string) $row['event'], $payload);
        }
    }

    return $taken;
}

/**
 * Queues the scheduled actions an event starts: one start for each action
 * whose event rule matches, the event carried with it; with the Workspace
 * off only the anchors of flows (ws_scheduled_running_only()). Like a start from a
 * chain, an action is not started more than WS_SCHEDULED_CHAIN_HOURLY times
 * an hour; contacts who joined a group are all queued, and those over the
 * limit wait for the next hours there (ws_starts_turn()). The starts stand at the head of a chain (no source action), at
 * depth 0 - or, for a workspace event a scheduled action's run caused, one
 * step below that run, and not at all past WS_SCHEDULED_CHAIN_DEPTH. A
 * workspace or booking event starts an action only when its creator may
 * read what it is about (ws_events_checks_creator()).
 *
 * @param int    $event_id
 * @param string $event
 * @param array  $payload
 * @return int how many were queued
 */
function ws_events_start($event_id, $event, $payload)
{
    if (!function_exists('ws_scheduled_join_ready') || !ws_scheduled_join_ready()) {
        return 0;
    }

    static $waiting = null;
    static $owners = array();

    if ($waiting === null) {
        $waiting = array();

        $flow_column = (function_exists('ws_flows_ready') && ws_flows_ready()) ? ', flow_id' : '';

        foreach ((array) db_items("SELECT id, rules, created_by" . $flow_column . " FROM ws_scheduled_actions WHERE status = 'active'" . ws_scheduled_actions_only() . ws_scheduled_running_only() . ws_scheduled_creator_enabled_only() . " AND rules LIKE '%\"event\"%'") as $row) {
            foreach ((array) json_decode((string) $row['rules'], true) as $rule) {
                if (is_array($rule) && in_array(($rule['type'] ?? ''), array('event', 'row', 'mention'), true)) {
                    $waiting[(int) $row['id']] = array('rule' => $rule, 'created_by' => (int) $row['created_by'], 'flow_id' => (int) ($row['flow_id'] ?? 0));
                }
            }
        }
    }

    $payload = (array) $payload;
    $depth = max(0, (int) ($payload['_depth'] ?? 0));
    $added_by = (int) ($payload['_flow'] ?? 0);
    $own_key = (string) ($payload['_key'] ?? '');
    unset($payload['_depth'], $payload['_flow'], $payload['_key']);

    if ($depth >= WS_SCHEDULED_CHAIN_DEPTH) {
        return 0;
    }

    $own = ws_events_checks_creator($event);
    $now = time();
    $queued = 0;
    $context = function ($payload) use ($event, $event_id) {
        return json_encode(array('event' => (string) $event, 'payload' => $payload, 'event_id' => (int) $event_id), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    };

    // A flow's start is named by its event and the second it was queued, so
    // one carried out twice makes one run (ws_flow_anchor_start_key()); the
    // number alone may come again once the table was emptied. An event that
    // names its own record starts a flow once for that record.
    $flow_payload = $payload + array('_event' => (int) $event_id . '-' . $now) + (($own_key !== '') ? array('_key' => $own_key) : array());

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

    foreach ($waiting as $action_id => $item) {
        if (!ws_events_rule_matches($item['rule'], $event, $payload)) {
            continue;
        }

        if (ws_events_own_failure($event, $payload, $item['flow_id']) || ws_events_own_group_add($event, $added_by, $item['flow_id'])) {
            continue;
        }

        // A rule of an archived channel's board does not run.
        if (ws_board_rule_stopped($event, $item['rule'], $item['flow_id'], $payload)) {
            continue;
        }

        // A mention starts only the flow it names.
        if (function_exists('ws_flow_mention_other_flow') && ws_flow_mention_other_flow($item['rule'], $payload, $item['flow_id'])) {
            continue;
        }

        if ($own && !ws_events_creator_sees($item['created_by'], $event, $payload)) {
            continue;
        }

        // A flow an e-mail campaign profile became: an event the profile
        // already served around the switch does not start it again.
        if (((int) ($item['rule']['switched_at'] ?? 0) > 0) && !ws_events_switch_starts($item['rule'], $event_id, $event, $payload)) {
            continue;
        }

        $waits = ws_starts_event_waits($event, $depth);
        $recent = $waits ? 0 : (int) db_value("SELECT COUNT(*) FROM ws_scheduled_queue WHERE action_id = '" . (int) $action_id . "' AND created_at > '" . ($now - 3600) . "'");

        // The owner no longer sees these records: the start is queued and
        // skipped there (ws_scheduled_rules_hold()).
        if (((int) $item['flow_id'] > 0) && !array_key_exists($item['created_by'], $owners)) {
            $owners[$item['created_by']] = ws_change_viewer_for_id($item['created_by']);
        }

        $lost = ((int) $item['flow_id'] > 0) && ws_events_right_lost($item['rule'], (string) (ws_events_catalog()[$event]['right'] ?? ''), $owners[$item['created_by']]);

        if ($lost) {
            ws_events_flow_missed($item['flow_id'], 'right');
        }

        if ($recent >= WS_SCHEDULED_CHAIN_HOURLY) {
            // The event starts nothing, now or later, and leaves no run.
            if (!$lost) {
                ws_events_flow_missed($item['flow_id'], ws_starts_event_waits($event, 0) ? 'chain' : 'hourly');
            }

            continue;
        }

        db("INSERT INTO ws_scheduled_queue (action_id, due_at, source_action_id, source_run_id, depth, status, created_at, taken_at, context)
            VALUES ('" . (int) $action_id . "', '" . ($waits ? ws_starts_due_at($action_id, $now) : $now) . "', 0, 0, '" . $depth . "', 'waiting', '" . $now . "', 0, '" . e((string) $context(((int) $item['flow_id'] > 0) ? $flow_payload : $payload)) . "')");
        $queued++;
    }

    return $queued;
}

/**
 * Does an event over the hourly limit wait for its turn? A contact who
 * joined a group does: hundreds join at once in an import, each once, and
 * none is to be left out. So does the moment an automatic e-mail is due
 * (pg_event_mail_starts()): one pass may tell every subscriber of a product.
 * One a run made is a chain and is stopped, as every other event is. Pure.
 *
 * @param string $event
 * @param int    $depth of the chain the event stands in, 0 at its head
 * @return bool
 */
function ws_starts_event_waits($event, $depth)
{
    return ((int) $depth <= 0) && (((string) $event === 'contact_group.joined') || in_array((string) $event, pg_event_mail_starts(), true));
}

/**
 * Is a start in the queue one that waits for its turn: an event that waits
 * (ws_starts_event_waits()) or a person who joined a channel, at the head of
 * a chain? Pure.
 *
 * @param array $item a ws_scheduled_queue row
 * @return bool
 */
function ws_starts_row_waits($item)
{
    if (((int) ($item['source_action_id'] ?? 0) > 0) || ((int) ($item['depth'] ?? 0) > 0)) {
        return false;
    }

    $carried = json_decode((string) ($item['context'] ?? ''), true);

    return is_array($carried) && (((int) ($carried['newcomer'] ?? 0) > 0) || ws_starts_event_waits((string) ($carried['event'] ?? ''), 0));
}

/**
 * The starts of an action that wait in the queue: an action waits for one
 * kind of event, so all at the head of a chain wait their turn. Pure.
 *
 * @param int $action_id
 * @return string a condition on ws_scheduled_queue
 */
function ws_starts_waiting_where($action_id)
{
    return "action_id = '" . (int) $action_id . "' AND status = 'waiting' AND source_action_id = 0 AND depth = 0";
}

/**
 * When a new start is due: now, or with those that came before and still
 * wait, never ahead of them (the queue is read by due_at, then id).
 *
 * @param int $action_id
 * @param int $now
 * @return int
 */
function ws_starts_due_at($action_id, $now)
{
    return max((int) $now, (int) db_value("SELECT due_at FROM ws_scheduled_queue WHERE " . ws_starts_waiting_where($action_id) . " ORDER BY created_at DESC, id DESC LIMIT 1"));
}

/**
 * Puts the waiting starts of an action off together, so the order they came
 * in stays.
 *
 * @param int $action_id
 * @param int $until
 */
function ws_starts_put_off($action_id, $until)
{
    db("UPDATE ws_scheduled_queue SET due_at = '" . (int) $until . "' WHERE " . ws_starts_waiting_where($action_id) . " AND due_at < '" . (int) $until . "'");
}

/**
 * Until when a start waits, 0 when it is its turn. Pure.
 *
 * @param int[] $filled    for each limit, when the start that fills it was made: the
 *                         newest but as many as the limit less one; 0 while it is not full
 * @param int   $open_runs the flow's open runs
 * @param int   $now
 * @return int
 */
function ws_starts_wait_until($filled, $open_runs, $now)
{
    $until = 0;

    foreach ((array) $filled as $at) {
        if (((int) $at > 0) && ((int) $at + 3600 > (int) $now)) {
            $until = max($until, (int) $at + 3600);
        }
    }

    if ((int) $open_runs >= WS_FLOW_MAX_OPEN_RUNS) {
        $until = max($until, (int) $now + WS_STARTS_LOOK);
    }

    return $until;
}

/**
 * Does the action still start on what waited? Its flow may have been
 * published again meanwhile, for another group or another start. Pure but
 * for the rule's own reads.
 *
 * @param array[] $rules   the action's rules now
 * @param array   $carried what the start carries
 * @return bool
 */
function ws_starts_still_meant($rules, $carried)
{
    foreach ((array) $rules as $rule) {
        if ((int) ($carried['newcomer'] ?? 0) > 0) {
            $channel_id = (int) ($rule['channel_id'] ?? 0);

            if ((($rule['type'] ?? '') === 'join') && (($channel_id === 0) || ($channel_id === (int) ($carried['channel_id'] ?? 0)))) {
                return true;
            }
        } elseif (ws_events_rule_matches($rule, (string) ($carried['event'] ?? ''), (array) ($carried['payload'] ?? array()))) {
            return true;
        }
    }

    return false;
}

/**
 * The read that finds whoever joined still there: the contact in the group,
 * the person in the channel. An event that is no join is asked nothing
 * here: its boxes read its record as it stands when they run. Pure.
 *
 * @param array $carried what the start carries
 * @return string a query that finds no row once they left or were deleted, '' for no join
 */
function ws_starts_there_sql($carried)
{
    if ((int) ($carried['newcomer'] ?? 0) > 0) {
        return "SELECT m.user_id FROM ws_channel_members m INNER JOIN user u ON u.user_id = m.user_id
            WHERE m.user_id = '" . (int) $carried['newcomer'] . "' AND m.channel_id = '" . (int) ($carried['channel_id'] ?? 0) . "' LIMIT 1";
    }

    if ((string) ($carried['event'] ?? '') !== 'contact_group.joined') {
        return '';
    }

    $payload = (array) ($carried['payload'] ?? array());

    return "SELECT x.contact_id FROM contacts_contact_groups_xref x INNER JOIN contacts c ON c.id = x.contact_id
        WHERE x.contact_id = '" . (int) ($payload['contact_id'] ?? 0) . "' AND x.contact_group_id = '" . (int) ($payload['group_id'] ?? 0) . "' LIMIT 1";
}

/**
 * How many times an hour a flow starts on its own: its own limit, or for a
 * role-3 owner that of all their flows, which is lower.
 *
 * @param array|null $owner ws_viewer()
 * @return int
 */
function ws_starts_hourly($owner)
{
    $hourly = min(WS_SCHEDULED_CHAIN_HOURLY, WS_FLOW_STARTS_HOURLY);

    return (is_array($owner) && (ws_flow_builder_kind($owner) === 'member')) ? min($hourly, WS_FLOW_MEMBER_STARTS_HOURLY) : $hourly;
}

/**
 * Whether it is the turn of a start just taken from the queue. The limits are
 * those that would refuse it later: the action's starts in the hour, and for
 * a flow its runs in the hour, by hand too, its open runs and the starts of
 * a role-3 owner's flows. A paused action, or one whose owner's account is
 * disabled, keeps its starts until it runs again; one that is cancelled or
 * gone lets all of them go, and one that starts on something else now lets
 * this one go. Whoever left meanwhile, or was deleted, starts nothing.
 *
 * @param array      $item    a ws_scheduled_queue row
 * @param array|null $target  its action, decoded
 * @param array      $carried what the start carries
 * @return string run | wait | drop
 */
function ws_starts_turn($item, $target, $carried)
{
    $action_id = (int) $item['action_id'];
    $status = (string) ($target['status'] ?? '');
    $now = time();

    if (($status !== 'active') && ($status !== 'paused')) {
        db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE " . ws_starts_waiting_where($action_id));

        return 'drop';
    }

    if (!ws_starts_still_meant($target['rules'], $carried)) {
        return 'drop';
    }

    $flow_id = (int) ($target['flow_id'] ?? 0);
    $why = '';

    if (($status === 'paused') || ws_flow_owner_disabled($target['created_by'])) {
        $until = $now + WS_STARTS_LOOK;
    } else {
        $newest = function ($sql, $limit) {
            return (int) db_value($sql . " LIMIT 1 OFFSET " . ((int) $limit - 1));
        };
        $filled = array($newest("SELECT taken_at FROM ws_scheduled_queue WHERE action_id = '" . $action_id . "' AND status IN ('taken', 'done')
            AND id <> '" . (int) $item['id'] . "' AND taken_at > '" . ($now - 3600) . "' ORDER BY taken_at DESC", WS_SCHEDULED_CHAIN_HOURLY));
        $open = 0;

        if ($flow_id > 0) {
            $runs = "SELECT started_at FROM ws_flow_runs WHERE started_at > '" . ($now - 3600) . "'";
            $filled[] = $newest($runs . " AND flow_id = '" . $flow_id . "' ORDER BY started_at DESC", WS_FLOW_STARTS_HOURLY);
            $open = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND status IN ('running', 'waiting')");

            if (ws_flow_builder_kind(ws_change_viewer_for_id($target['created_by'])) === 'member') {
                $filled[] = $newest($runs . " AND actor_id = '" . (int) $target['created_by'] . "' ORDER BY started_at DESC", WS_FLOW_MEMBER_STARTS_HOURLY);
            }
        }

        $until = ws_starts_wait_until($filled, $open, $now);
        $why = ($open >= WS_FLOW_MAX_OPEN_RUNS) ? 'open' : 'waits';
    }

    if ($until <= $now) {
        $there = ws_starts_there_sql($carried);

        return (($there === '') || ((int) db_value($there) > 0)) ? 'run' : 'drop';
    }

    db("UPDATE ws_scheduled_queue SET status = 'waiting' WHERE id = '" . (int) $item['id'] . "' AND status = 'taken'");
    ws_starts_put_off($action_id, $until);

    if ($why !== '') {
        ws_events_flow_missed($flow_id, $why);
    }

    return 'wait';
}

/**
 * How many starts wait for their turn, for a flow's list of runs; null for a
 * flow whose start does not wait.
 *
 * @param int $flow_id
 * @return array|null count, hourly (how many start in an hour)
 */
function ws_flow_starts_waiting($flow_id)
{
    $anchor = ws_scheduled_join_ready() ? ws_flow_anchor($flow_id) : null;

    if (!$anchor) {
        return null;
    }

    foreach ((array) $anchor['rules'] as $rule) {
        if ((($rule['type'] ?? '') === 'join') || ((($rule['type'] ?? '') === 'event') && ws_starts_event_waits($rule['event'] ?? '', 0))) {
            return array(
                'count'  => (int) db_value("SELECT COUNT(*) FROM ws_scheduled_queue WHERE " . ws_starts_waiting_where($anchor['id'])),
                'hourly' => ws_starts_hourly(ws_change_viewer_for_id($anchor['created_by'])),
            );
        }
    }

    return null;
}

/**
 * Has the one a start belongs to lost the right to the records of its
 * event? Asked of an event rule alone: a table's or a channel's start asks
 * its table or channel. Pure.
 *
 * @param array      $rule   the start's rule
 * @param string     $right  the event's right (ws_events_catalog())
 * @param array|null $viewer the flow's owner
 * @return bool
 */
function ws_events_right_lost($rule, $right, $viewer)
{
    return ((string) ($rule['type'] ?? '') === 'event') && ((string) $right !== '') && empty($viewer[$right]);
}

/**
 * Tells the owner of a flow that an event did not start it, or that starts
 * wait for their turn (ws_flow_start_missed()), and the Site Log. Asked once
 * a flow and reason in a request: a batch may hold hundreds of such events.
 *
 * @param int    $flow_id 0 for a scheduled action, whose card tells its runs
 * @param string $why     hourly | chain | waits | open | right
 */
function ws_events_flow_missed($flow_id, $why)
{
    static $told = array();

    $flow_id = (int) $flow_id;

    if (($flow_id <= 0) || isset($told[$flow_id . ':' . $why]) || !function_exists('ws_flow_start_missed')) {
        return;
    }

    $told[$flow_id . ':' . $why] = true;
    $flow = ws_flow($flow_id);

    if (!is_array($flow) || ((string) $flow['status'] !== 'live')) {
        return;
    }

    $version = ws_flow_version((int) $flow['version_id']);
    $name = (string) $flow['name'];

    switch ($why) {
        case 'hourly':
            $text = lang(array('string' => 'Flow “{var:1}” starts on its own at most {var:2} times an hour. More happened within the hour, and what came after that started nothing.', 'vars' => array($name, WS_SCHEDULED_CHAIN_HOURLY)));
            break;

        case 'chain':
            $text = lang(array('string' => 'Flow “{var:1}” starts on its own at most {var:2} times an hour. What another flow set off after that started nothing.', 'vars' => array($name, WS_SCHEDULED_CHAIN_HOURLY)));
            break;

        case 'waits':
            $text = lang(array('string' => 'Flow “{var:1}” starts on its own at most {var:2} times an hour. More came within the hour: they wait and start in the next hours, in the order they came.', 'vars' => array($name, ws_starts_hourly(ws_change_viewer_for_id($flow['owner_id'])))));
            break;

        case 'open':
            $text = lang(array('string' => 'Flow “{var:1}” has {var:2} runs open. What came after that waits and starts once some of the runs end, in the order it came.', 'vars' => array($name, WS_FLOW_MAX_OPEN_RUNS)));
            break;

        default:
            $text = lang(array('string' => 'Flow “{var:1}” no longer starts on its own: you may no longer see the records it starts on.', 'vars' => $name));
    }

    if (ws_flow_start_missed($flow, is_array($version) ? ws_flow_graph_of($version) : null, $text) > 0) {
        log_activity($text, ws_person_name((int) $flow['owner_id']));
    }
}

/**
 * Whether an event starts a flow an e-mail campaign profile became
 * (its start rule carries profile_id and switched_at), judged by the event's
 * own second (pg_profile_flow_event_starts()).
 *
 * @param array  $rule
 * @param int    $event_id ws_events_in id
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function ws_events_switch_starts($rule, $event_id, $event, $payload)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

    return pg_profile_flow_event_starts($rule, (int) $event_id, (string) $event, (array) $payload);
}

/**
 * What the placeholders of an action started by an event become, for the
 * action's creator: the event's name, the record's tag, its link and name,
 * a form's fields, the customer, an order's amount and status. Each is
 * filled only where the creator may see the record; in place of a name
 * withheld or missing stands the kind's own word (ws_events_title_word()).
 *
 * @param array  $viewer the creator
 * @param string $event
 * @param array  $payload
 * @return array placeholder => value
 */
function ws_events_fill_values($viewer, $event, $payload)
{
    $catalog = ws_events_catalog();
    list($type, $id) = ws_events_record_of($event, $payload);
    $info = $catalog[$event] ?? null;
    $word = ws_events_title_word($event, $type, (string) ($info['record'] ?? ''));
    $values = array(
        '{{event}}'         => $info ? (string) $info['label'] : (string) $event,
        '{{record}}'        => '',
        '{{record_link}}'   => '',
        '{{record_title}}'  => $word,
        '{{form_fields}}'   => '',
        '{{customer}}'      => '',
        '{{amount}}'        => '',
        '{{amount_due}}'    => '',
        '{{record_status}}' => '',
        '{{actor}}'         => '',
        '{{message}}'       => '',
    );

    // A failed run: its channel's tag, the flow's name and the box's
    // sentence, only for a creator who reads the run.
    if ((string) $event === 'workspace.flow.run.failed') {
        if (!is_array($viewer) || !ws_events_creator_sees((int) ($viewer['id'] ?? 0), $event, (array) $payload)) {
            return $values;
        }

        $values['{{record}}'] = (($type !== '') && ($id > 0)) ? '<#' . $type . ':' . $id . '>' : '';
        $values['{{record_title}}'] = ((string) ($payload['flow_name'] ?? '') !== '') ? (string) $payload['flow_name'] : $word;
        $values['{{message}}'] = trim((string) ($payload['box'] ?? '') . ': ' . (string) ($payload['sentence'] ?? ''), ': ');

        return $values;
    }

    if (($type === '') || ($id <= 0)) {
        return $values;
    }

    $values['{{record}}'] = '<#' . $type . ':' . $id . '>';

    $refs = ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $type, 'id' => $id)));
    $ref = $refs[$type . ':' . $id] ?? null;

    if (ws_events_is_own($event)) {
        return ws_events_own_values($viewer, $event, (array) $payload, $values, $ref);
    }

    if (!$ref || !$ref['known']) {
        return $values;
    }

    $values['{{record_title}}'] = (trim((string) $ref['label']) !== '') ? (string) $ref['label'] : $word;
    $values['{{record_link}}'] = ws_events_absolute_url($ref['url']);

    switch ($type) {
        case 'order':
            $order = db_item("SELECT * FROM orders WHERE id = '" . $id . "'");

            if (is_array($order)) {
                $statuses = ws_events_order_statuses();
                $status = (($event === 'order.status_changed') && ((string) ($payload['status'] ?? '') !== '')) ? (string) $payload['status'] : (string) $order['status'];
                $values['{{customer}}'] = ws_events_person_name($order['billing_company'], pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country']), pg_privacy_shown_address($order['billing_email_address']));
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
                $values['{{amount}}'] = ws_order_money_out($order, (int) $order['total']);
                $values['{{amount_due}}'] = ws_order_money_out($order, pg_order_amount_due($order));
                $values['{{record_status}}'] = (string) ($statuses[$status] ?? $status);
            }

            break;

        case 'contact':
            $values['{{customer}}'] = (string) $ref['label'];
            break;

        case 'form':
            $values['{{form_fields}}'] = ws_events_form_text($id);
            $contact_id = (int) (pg_contact_since_rows('forms', (array) db_items("SELECT contact_id, submitted_timestamp FROM forms WHERE id = '" . $id . "'"))[0]['contact_id'] ?? 0);

            if (($contact_id > 0) && !empty($viewer['contacts'])) {
                $contact = ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => 'contact', 'id' => $contact_id)))['contact:' . $contact_id] ?? null;
                $values['{{customer}}'] = ($contact && $contact['known']) ? (string) $contact['label'] : '';
            } elseif (($contact_id <= 0) && !empty($viewer['contacts'])) {
                // A form that makes no contact still has the address it was sent from.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
                $values['{{customer}}'] = ws_events_person_name('', '', get_submitter_email_address($id));
            }

            break;
    }

    return $values;
}

/**
 * What {{record_title}} reads where the name is withheld from the action's
 * creator or there is none: the word of the record's kind, "a contact",
 * "an order". It goes by the event and the kind alone, so a record withheld,
 * one deleted since and one the event never found read the same. Where the
 * title is not the tagged record's name (a failed run's flow, a request, an
 * e-mail's subject) the word is that thing's. Pure.
 *
 * @param string $event
 * @param string $type   the kind of the event's record (ws_events_record_of()), '' when it has none
 * @param string $record the kind the catalogue gives the event, '' for an event about no record
 * @return string '' for an event about no record
 */
function ws_events_title_word($event, $type, $record)
{
    switch ((string) $event) {
        case 'workspace.flow.run.failed':
            return lang('a flow');
        case 'workspace.approval.decided':
            return lang('an approval request');
        case 'workspace.mail.received':
            return lang('a message');
    }

    $kind = ((string) $type !== '') ? (string) $type : (string) $record;

    return ($kind !== '') ? ws_tag_neutral_label($kind, 0) : '';
}

/**
 * A text whose {{record_title}} is about to be filled with the word of the
 * record's kind (ws_events_title_word()): the word written in, its first
 * letter upper-cased, where the placeholder opens the text, a line or a
 * sentence; the others are left to be filled. Filled with a name, the text
 * is as it was.
 *
 * @param string $text
 * @param string $title   what {{record_title}} becomes
 * @param string $event
 * @param array  $payload
 * @return string
 */
function ws_events_title_opening($text, $title, $event, $payload)
{
    $title = (string) $title;
    $record = (string) (ws_events_catalog()[$event]['record'] ?? '');

    if (($title === '') || ($title !== ws_events_title_word($event, ws_events_record_of($event, $payload)[0], $record))) {
        return (string) $text;
    }

    $opening = pg_initials_upper(mb_substr($title, 0, 1)) . mb_substr($title, 1);

    return (string) preg_replace_callback('/(^\s*|\n\s*|[.!?]\s+)\{\{record_title\}\}/', function ($match) use ($opening) {
        return $match[1] . $opening;
    }, (string) $text);
}

/**
 * What {{customer}} reads: the first of the company, the person's name and
 * the e-mail address that is filled in, as a customer who stopped ordering
 * is named (flow_no_order.php). An empty one leaves "Hello ,". Pure.
 *
 * @param string|null $company
 * @param string|null $name
 * @param string|null $email
 * @return string
 */
function ws_events_person_name($company, $name, $email)
{
    foreach (array($company, $name, $email) as $text) {
        if (trim((string) $text) !== '') {
            return trim((string) $text);
        }
    }

    return '';
}

/**
 * A panel address as a whole one, for an e-mail or a webhook: the site's
 * scheme and host before a path that starts at the root.
 *
 * @param string $url
 * @return string
 */
function ws_events_absolute_url($url)
{
    $url = (string) $url;

    return (($url !== '') && (substr($url, 0, 1) === '/') && defined('URL_SCHEME') && defined('HOSTNAME_SETTING'))
        ? URL_SCHEME . HOSTNAME_SETTING . $url
        : $url;
}

/**
 * What the placeholders become for one of the workspace's own events, for
 * the action's creator: the task or the channel tagged, its name and link,
 * the status the task moved to or how the request ended, who did it, and a
 * guest's name and words. The name and the link only where the creator may
 * read the record or the channel, else the word $values came with; the tag
 * is drawn for each reader by their own rights.
 *
 * @param array      $viewer  the creator
 * @param string     $event
 * @param array      $payload
 * @param array      $values  what ws_events_fill_values() has so far
 * @param array|null $ref     the record, resolved for the creator
 * @return array placeholder => value
 */
function ws_events_own_values($viewer, $event, $payload, $values, $ref)
{
    $known = $ref && $ref['known'];
    $word = $values['{{record_title}}'];

    if ($known) {
        $values['{{record_title}}'] = (trim((string) $ref['label']) !== '') ? (string) $ref['label'] : $word;
        $values['{{record_link}}'] = ws_events_absolute_url($ref['url']);
    }

    if ((int) ($payload['actor_id'] ?? 0) > 0) {
        $values['{{actor}}'] = '<@user:' . (int) $payload['actor_id'] . '>';
    }

    if (strpos($event, 'workspace.task.') === 0) {
        $values['{{record_status}}'] = $known ? ws_task_status_label((string) ($payload['status'] ?? '')) : '';

        return $values;
    }

    // A request or a guest's message: what it says only to a creator who
    // reads its channel still; the link opens the message itself.
    $channel = ws_channel((int) ($payload['channel_id'] ?? 0));

    if (!$channel || !is_array($viewer) || empty($viewer['member']) || !ws_can_read_channel($viewer, $channel)) {
        return $values;
    }

    $message_id = (int) ($payload['message_id'] ?? 0);
    $link = (defined('OUTPUT_PATH') && defined('OUTPUT_SOFTWARE_DIRECTORY'))
        ? ws_events_absolute_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'] . (($message_id > 0) ? '&message=' . $message_id : ''))
        : '';

    if ($event === 'workspace.approval.decided') {
        $values['{{record_title}}'] = (trim((string) ($payload['title'] ?? '')) !== '') ? (string) $payload['title'] : $word;
        $values['{{record_link}}'] = $link;
        $values['{{record_status}}'] = (string) (ws_events_approval_outcomes()[(string) ($payload['status'] ?? '')] ?? '');

        return $values;
    }

    $values['{{record_link}}'] = $link;

    // An e-mail: who wrote and the subject; its text stays on the card.
    if ($event === 'workspace.mail.received') {
        $values['{{record_title}}'] = (trim((string) ($payload['subject'] ?? '')) !== '') ? (string) $payload['subject'] : $word;
        $values['{{customer}}'] = (string) ($payload['customer'] ?? '');

        return $values;
    }

    $values['{{customer}}'] = (string) ($payload['guest'] ?? '');
    $values['{{message}}'] = (string) ($payload['text'] ?? '');

    return $values;
}

/**
 * The answer of a date, a date and time or a time field as the site writes
 * it, and any other answer as it stands. The zero date is no answer; words
 * given before the field became a date stay as they were typed.
 *
 * @param string $value the stored answer, trimmed
 * @param string $type  the field's type
 * @return string
 */
function ws_events_form_moment($value, $type)
{
    $shapes = array(
        'date'          => array('/^\d{4}-\d{2}-\d{2}$/D', 'date'),
        'date and time' => array('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2})?$/D', 'date_and_time'),
        'time'          => array('/^\d{2}:\d{2}(?::\d{2})?$/D', 'time'),
    );

    if (!isset($shapes[$type]) || !preg_match($shapes[$type][0], $value)) {
        return $value;
    }

    if (strpos($value, '0000-00-00') === 0) {
        return '';
    }

    $time = strtotime($value);

    return ($time === false) ? $value : pg_short_time_text($time, $shapes[$type][1]);
}

/**
 * The fields of submitted forms as they were filled in, in the order of the
 * form: a label and a value each, the values of one field (the boxes ticked)
 * joined. A file is never written out - only that one is attached - nor a
 * signature, nor a field kept for the office; a field left empty is left
 * out, and so is one whose file is no longer there.
 *
 * @param int[] $form_ids submissions (forms.id)
 * @param int   $limit    the most fields of each, 0 for all
 * @return array submission id => [[label, value], ...]
 */
function ws_events_form_values($form_ids, $limit = 0)
{
    $form_ids = array_values(array_unique(array_filter(array_map('intval', (array) $form_ids))));

    if (empty($form_ids)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $fields = array();

    foreach ((array) db_items("SELECT form_data.form_id, form_data.form_field_id, form_data.name, form_data.data,
            form_data.type AS data_type, form_fields.label, form_fields.type, form_fields.wysiwyg, form_fields.office_use_only,
            files.id AS stored_file_id
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        LEFT JOIN files ON files.id = form_data.file_id
        WHERE form_data.form_id IN (" . implode(',', $form_ids) . ")
        ORDER BY form_data.form_id, form_fields.sort_order, form_data.id
        LIMIT 2000") as $row) {
        $type = (string) ($row['type'] ?? '');

        if (($type === 'information') || ((int) ($row['office_use_only'] ?? 0) === 1)) {
            continue;
        }

        $label = trim(strip_tags((string) (($row['label'] ?? '') !== '' ? $row['label'] : $row['name'])));
        $label = rtrim(preg_replace('/\s+/u', ' ', $label), ': ');

        // An empty upload and a signature not drawn have a row too, with no
        // file; a drawn signature is a file itself.
        $stored = ((int) ($row['stored_file_id'] ?? 0) > 0);

        if ($type === 'signature') {
            $value = $stored ? lang('(signed)') : '';
        } elseif (($type === 'file upload') || $stored) {
            $value = $stored ? lang('(file attached)') : '';
        } else {
            $value = (string) $row['data'];

            // A rich text answer as text; a "<" typed into a plain field stays.
            if (($type === 'text area') && pg_form_answer_is_rich($value, (string) ($row['data_type'] ?? ''), (int) ($row['wysiwyg'] ?? 0) === 1)) {
                $value = pg_form_rich_answer_text($value);
            }

            $value = ws_events_form_moment(trim(preg_replace('/\s+/u', ' ', $value)), $type);
        }

        if (($value === '') || ($label === '')) {
            continue;
        }

        $key = ((int) $row['form_field_id'] > 0) ? 'f' . (int) $row['form_field_id'] : 'n' . $row['name'];
        $form_id = (int) $row['form_id'];

        if (isset($fields[$form_id][$key])) {
            $fields[$form_id][$key][1] .= ', ' . $value;
            continue;
        }

        $fields[$form_id][$key] = array($label, $value);
    }

    $out = array();

    foreach ($fields as $form_id => $list) {
        $list = array_values($list);

        foreach ($list as $index => $field) {
            $list[$index][1] = mb_substr($field[1], 0, 300);
        }

        $out[$form_id] = ($limit > 0) ? array_slice($list, 0, $limit) : $list;
    }

    return $out;
}

/**
 * The fields of one submission as lines of text, for {{form_fields}}.
 *
 * @param int $form_id
 * @return string
 */
function ws_events_form_text($form_id)
{
    $lines = array();

    foreach (ws_events_form_values(array((int) $form_id))[(int) $form_id] ?? array() as $field) {
        $lines[] = $field[0] . ': ' . $field[1];
    }

    return implode("\n", $lines);
}

/**
 * The cards of the submitted forms tagged in a text: one under the message
 * for each form the reader may open (ws_refs_resolve() gave it its fields),
 * with the first fields and a link to the submission.
 *
 * @param string $body
 * @param array  $refs ws_refs_resolve() output covering the text's tokens
 * @return string HTML
 */
function ws_form_cards_html($body, $refs)
{
    if (strpos((string) $body, '<#form:') === false) {
        return '';
    }

    $html = '';
    $seen = array();

    foreach (ws_tokens($body) as $token) {
        $key = $token['type'] . ':' . (int) $token['id'];

        if (($token['type'] !== 'form') || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $ref = $refs[$key] ?? null;

        if (!$ref || !$ref['known'] || empty($ref['fields'])) {
            continue;
        }

        $rows = '';

        foreach ($ref['fields'] as $field) {
            $rows .= '<dt>' . h($field[0]) . '</dt><dd>' . h(mb_substr((string) $field[1], 0, 160)) . '</dd>';
        }

        $head = '<i class="bi bi-ui-checks" aria-hidden="true"></i><span>' . h($ref['label']) . '</span>'
            . (((string) $ref['meta'] !== '') ? '<small>' . h($ref['meta']) . '</small>' : '');

        $html .= '<div class="ws-form-card">'
            . (((string) $ref['url'] !== '') ? '<a class="ws-form-card-head" href="' . h($ref['url']) . '">' . $head . '</a>' : '<div class="ws-form-card-head">' . $head . '</div>')
            . '<dl class="ws-form-card-fields">' . $rows . '</dl></div>';
    }

    return $html;
}

/**
 * The customer of an order, as the channels name customers: its contact,
 * the account that bought it (pg_order_rights_user_id(): of a counter sale
 * the buyer's, not the cashier's), its current account.
 *
 * @param int $order_id
 * @return array contact_id, user_id, erp_account_id
 */
function ws_watch_order_customer($order_id)
{
    $erp = function_exists('pg_schema_has') && pg_schema_has('orders', 'erp_account_id');
    $type = function_exists('pg_schema_has') && pg_schema_has('orders', 'type');
    $row = db_item("SELECT id, order_date, contact_id, user_id" . ($type ? ', type' : ", '' AS type") . ($erp ? ', erp_account_id' : '') . " FROM orders WHERE id = '" . (int) $order_id . "'");

    return array(
        'contact_id'     => is_array($row) ? (int) pg_contact_since_rows('orders', array($row))[0]['contact_id'] : 0,
        'user_id'        => is_array($row) ? pg_order_rights_user_id($row) : 0,
        'erp_account_id' => (is_array($row) && $erp) ? (int) $row['erp_account_id'] : 0,
    );
}

/**
 * The channels that watch a record: the ones it was tagged in, and - for an
 * order and a contact - the ones about its customer. Team channels only
 * (public and private), not archived, watching.
 *
 * @param string $type
 * @param int    $id
 * @return array[] channel rows
 */
function ws_watch_channels($type, $id)
{
    $id = (int) $id;
    $where = array();

    $tagged = array_map('intval', (array) db_values("SELECT DISTINCT channel_id FROM ws_refs
        WHERE ref_type = '" . e($type) . "' AND ref_id = '" . $id . "' AND channel_id > 0
        LIMIT 200"));

    if (!empty($tagged)) {
        $where[] = "id IN (" . implode(',', $tagged) . ")";
    }

    $customer = array('contact_id' => 0, 'user_id' => 0, 'erp_account_id' => 0);

    if ($type === 'order') {
        $customer = ws_watch_order_customer($id);
    } elseif ($type === 'contact') {
        $customer['contact_id'] = $id;
    }

    if ($customer['contact_id'] > 0) {
        $where[] = "(contact_id = '" . $customer['contact_id'] . "'" . pg_contact_since_sql('ws_channels', $customer['contact_id']) . ")";
    }

    if (function_exists('ws_customer_ready') && ws_customer_ready()) {
        if ($customer['user_id'] > 0) {
            $where[] = "(customer_type = 'user_account' AND customer_id = '" . $customer['user_id'] . "')";
        }

        if ($customer['erp_account_id'] > 0) {
            $where[] = "(customer_type = 'erp_account' AND customer_id = '" . $customer['erp_account_id'] . "')";
        }
    }

    if (empty($where)) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_channels
        WHERE archived_at = 0 AND kind IN ('public', 'private') AND watch = 1 AND (" . implode(' OR ', $where) . ")
        ORDER BY last_message_at DESC
        LIMIT " . WS_WATCH_CHANNELS);
}

/**
 * The line a watching channel is told: the record's tag and what happened.
 * Nothing else of the record - its tag is drawn for each reader by their
 * own rights.
 *
 * @param string $event
 * @param string $type
 * @param int    $id
 * @param array  $payload
 * @return string '' when the event says nothing to a channel
 */
function ws_watch_line($event, $type, $id, $payload)
{
    $tag = '<#' . $type . ':' . (int) $id . '>';

    switch ($event) {
        case 'order.created':
            return lang(array('string' => 'New order: {var:1}', 'vars' => $tag));

        case 'order.status_changed':
            $statuses = ws_events_order_statuses();
            $status = (string) ($payload['status'] ?? '');

            return ($status !== '') ? lang(array('string' => 'The status of {var:1} is now {var:2}', 'vars' => array($tag, $statuses[$status] ?? $status))) : '';

        case 'order.shipped':
            return lang(array('string' => '{var:1} was shipped', 'vars' => $tag));

        case 'order.delivered':
            return lang(array('string' => '{var:1} was delivered', 'vars' => $tag));

        case 'order.cancelled':
            return lang(array('string' => '{var:1} was cancelled', 'vars' => $tag));

        case 'customer.updated':
        case 'product.updated':
            return lang(array('string' => '{var:1} was updated', 'vars' => $tag));

        case 'stock.low':
            return lang(array('string' => '{var:1} is running low in stock', 'vars' => $tag));
    }

    return '';
}

/**
 * Is a watch line a repeat: the newest line the channel was told about the
 * same record within the quiet window already says it? A burst of the same
 * event leaves one line, while a record that moves back to what an older
 * line said (paid, shipped, paid again) is told again. Pure.
 *
 * @param string   $body   the line to write
 * @param string[] $recent the channel's lines about the record in the window, newest first
 * @return bool
 */
function ws_watch_is_repeat($body, $recent)
{
    $recent = array_values((array) $recent);

    return !empty($recent) && ((string) $recent[0] === (string) $body);
}

/**
 * Tells the channels watching an event's record about it, in a line each. A
 * channel whose newest line about the record within WS_WATCH_QUIET seconds
 * says the same is not told again (ws_watch_is_repeat()).
 *
 * @param string $event
 * @param array  $payload
 * @return int how many channels were told
 */
function ws_watch_write($event, $payload)
{
    if (!ws_events_watched($event) || !ws_watch_ready()) {
        return 0;
    }

    list($type, $id) = ws_events_record_of($event, $payload);

    if (($type === '') || ($id <= 0)) {
        return 0;
    }

    $body = ws_watch_line($event, $type, $id, $payload);

    if ($body === '') {
        return 0;
    }

    $told = 0;
    $since = time() - WS_WATCH_QUIET;
    $tag = addcslashes(e('<#' . $type . ':' . (int) $id . '>'), '%_');

    foreach (ws_watch_channels($type, $id) as $channel) {
        $last = db_value("SELECT body FROM ws_messages
            WHERE channel_id = '" . (int) $channel['id'] . "' AND sender_kind = 'system' AND created_at > '" . $since . "'
            AND body LIKE '%" . $tag . "%'
            ORDER BY id DESC LIMIT 1");

        if (ws_watch_is_repeat($body, ($last === null || $last === false) ? array() : array((string) $last))) {
            continue;
        }

        ws_message_system((int) $channel['id'], $body);
        $told++;
    }

    return $told;
}

/**
 * Whether a channel hears about the records it watches, for its settings:
 * null where it cannot (the database is older, a discussion, a guest's
 * room).
 *
 * @param array $channel
 * @return bool|null
 */
function ws_watch_channel_state($channel)
{
    if (!ws_watch_ready() || !in_array((string) ($channel['kind'] ?? ''), array('public', 'private'), true)) {
        return null;
    }

    return (int) ($channel['watch'] ?? 1) === 1;
}

/**
 * What the scheduled actions' form needs to offer an event rule, for this
 * person: the events whose records they may see, the forms, the statuses of
 * an order, and for the workspace's own events the values of their filter
 * and the channels they may be narrowed to. Null where the database is
 * older.
 *
 * @param array $viewer
 * @return array|null
 */
function ws_events_js_config($viewer)
{
    if (!ws_events_ready() || !function_exists('ws_scheduled_join_ready') || !ws_scheduled_join_ready()) {
        return null;
    }

    $pairs = function ($map) {
        $out = array();

        foreach ($map as $value => $label) {
            $out[] = array($value, $label);
        }

        return $out;
    };

    // The values of a workspace event's filter, with what the list calls them.
    $own_filters = array(
        'task_status' => array('filter_label' => lang('Status it moves to'), 'any' => lang('Any status'), 'options' => $pairs(ws_task_statuses())),
        'outcome'     => array('filter_label' => lang('How it ended'), 'any' => lang('However it ended'), 'options' => $pairs(ws_events_approval_outcomes())),
        'transport'   => array('filter_label' => lang('How it came'), 'any' => lang('Any way'), 'options' => $pairs(ws_mail_transport_labels())),
        'problem_kind' => array('filter_label' => lang('Kind of problem'), 'any' => lang('Any kind'), 'options' => $pairs(ws_events_problem_kinds())),
        'rhythm_stage' => array('filter_label' => lang('Rhythm stage'), 'any' => lang('Any stage'), 'options' => $pairs(ws_events_rhythm_stages())),
    );

    $list = array();
    $channels = false;

    foreach (ws_events_catalog() as $key => $info) {
        if (empty($viewer[$info['right']])) {
            continue;
        }

        $list[$key] = array('label' => $info['label'], 'filter' => $info['filter']);

        if (isset($own_filters[$info['filter']])) {
            $list[$key] += $own_filters[$info['filter']];
        }

        // The start box's "Also when no tracking number is entered", with
        // what its summary line says either way.
        if (ws_flow_event_takes_untracked($key)) {
            $list[$key]['untracked'] = array(
                'label' => lang('Also when no tracking number is entered'),
                'help'  => lang('The flow also starts when an address is marked shipped without a tracking number. Webhooks, SMS and WhatsApp messages still wait for a number.'),
                'on'    => lang('tracked or not'),
                'off'   => lang('only when tracked'),
            );
        }

        if (ws_flow_event_takes_days($key)) {
            $list[$key]['days_before'] = array('first' => PG_EVENT_DAYS_BEFORE, 'max' => PG_EVENT_DAYS_BEFORE_MAX);
        }

        // The contact groups, read only for someone who may wait for it.
        if ($info['filter'] === 'group') {
            $list[$key] += array('filter_label' => lang('Contact group'), 'any' => lang('Any contact group'), 'options' => $pairs(ws_events_contact_groups()));
        }

        // A board's columns are a channel's: the list of each channel the
        // person reads comes in stages, chosen after the channel.
        if ($info['filter'] === 'stage') {
            $list[$key] += array('filter_label' => lang('Column it comes to'), 'any' => lang('Any column'), 'per_channel' => true);
        }

        if (!empty($info['channel'])) {
            $list[$key]['channel'] = true;
            $channels = true;
        }
    }

    if (empty($list)) {
        return null;
    }

    $forms = array();

    if (isset($list['form.submitted'])) {
        foreach (ws_events_forms() as $page_id => $name) {
            $forms[] = array($page_id, $name);
        }
    }

    $channel_list = $channels ? ws_events_channels($viewer) : array();

    return array(
        'list'     => $list,
        'forms'    => $forms,
        'statuses' => $pairs(ws_events_order_statuses()),
        'channels' => $channel_list,
        // The board columns of those channels, for the column filter and the
        // column field of the task boxes.
        'stages'   => function_exists('ws_events_channel_stages') ? ws_events_channel_stages(array_column($channel_list, 0)) : (object) array(),
    );
}

/**
 * The texts of the channel's watch switch.
 *
 * @return array key => text
 */
function ws_events_js_strings()
{
    return array(
        'watch_label'          => lang('Write the events of the records tied to it in the channel'),
        'watch_help'           => lang('The orders of the channel\'s customer and the orders, products and contacts tagged here: a line when one is placed, shipped, cancelled or changed. Only the tag and what happened are written; amounts and addresses are not.'),
    );
}
