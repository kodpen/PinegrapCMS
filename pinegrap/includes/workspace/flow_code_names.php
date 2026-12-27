<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the names of the stored codes an event hands to a flow: an
 * order's status, a subscription's, how money came. The value itself stays
 * the code (ws_flow_event_outputs()), which a condition compares and offers
 * by these names; a text prints the name through the value beside it
 * (<key>_text, ws_flow_trigger_worded()). Each list is the one a screen of
 * the site names the code by, where there is one.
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
 * The lists by name, each a function that gives code => name. Pure.
 *
 * @return array list => callable
 */
function ws_flow_code_lists()
{
    // A function that gives the name of one code, asked for each of these.
    $each = function ($codes, $name) {
        $names = array();

        foreach ($codes as $code) {
            $names[$code] = (string) call_user_func($name, $code);
        }

        return $names;
    };
    // The ERP's files answer only behind their gate.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    return array(
        // Orders, returns, subscriptions.
        'return_reason'       => 'pg_return_reasons',
        'refund_method'       => 'pg_return_refund_methods',
        'order_status'        => function () { return array_diff_key(ws_events_order_statuses(), array('incomplete' => 1)); },
        'order_any_status'    => 'ws_events_order_statuses',
        'order_type'          => function () { return array('online' => lang('Online'), 'local' => lang('Local'), 'marketplace' => lang('Marketplace')); },
        'proof_answered_by'   => function () { return array('buyer' => lang('Buyer'), 'staff' => lang('Staff')); },
        'problem_settled'     => function () { return array('delivered' => lang('Delivered'), 'scanned' => lang('The label was scanned'), 'status_changed' => lang('Its status changed')); },
        'carrier'             => function () { return array_map(function ($carrier) { return $carrier['name']; }, pg_shipping_carriers()); },
        'marketplace'         => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_registry.php');

            return array_map(function ($row) { return (string) $row['name']; }, array_filter(pg_connections_registry(), function ($row) {
                return isset($row['covers']['marketplace']);
            }));
        },
        'follow_kind'         => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');

            return pg_order_follow_kind_labels();
        },
        'problem_kind'        => 'ws_events_problem_kinds',
        'credit_kind'         => function () { return array_diff_key(pg_credit_kinds(), array('gift' => 1)); },
        'cart_quote_status'   => function () use ($each) { return $each(pg_cart_quote_statuses(), 'pg_cart_quote_state_label'); },
        'subscription_status' => function () use ($each) { return $each(pg_subscription_statuses(), 'pg_subscription_customer_status_label'); },
        'review_status'       => function () { return array('published' => lang('Published'), 'pending' => lang('Awaiting approval'), 'scheduled' => lang('Scheduled')); },
        'rhythm_stage'        => 'pg_customer_rhythm_stage_labels',

        // ERP.
        'invoice_direction'   => function () { return ws_flow_record_get_invoice_words('direction'); },
        'invoice_type'        => function () { return ws_flow_record_get_invoice_words('document'); },
        'invoice_status'      => function () { return ws_flow_record_get_invoice_words('status'); },
        'edoc_status'         => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');

            return array_map(function ($label) { return (string) $label[0]; }, erp_edoc_status_labels());
        },
        'receipt_direction'   => function () { return array('collection' => lang('Receipt'), 'payment' => lang('Payment')); },
        'receipt_method'      => function () { return array('cash' => lang('Cash'), 'transfer' => lang('Bank transfer'), 'card' => lang('Card'), 'cheque' => lang('Cheque'), 'other' => lang('Other')); },
        'edoc_invoice_type'   => function () use ($each) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');

            return $each(array('SATIS', 'IADE', 'TEVKIFAT', 'ISTISNA', 'OZELMATRAH', 'IHRACKAYITLI', 'KONAKLAMAVERGISI', 'SGK'), 'erp_edoc_inbox_type_label');
        },
        'erp_quote_status'    => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

            return array_diff_key(array_map(function ($label) { return (string) $label[0]; }, erp_quote_statuses()), array('expired' => 1));
        },
        'quote_answered_by'   => function () { return array('customer' => lang('Customer'), 'staff' => lang('Staff')); },

        // Customers and mail.
        'consent_channel'     => function () { return array('email' => lang('E-mail'), 'sms' => lang('SMS'), 'call' => lang('Phone call'), 'contract' => lang('Contract'), 'push' => lang('Notification')); },
        'consent_purpose'     => function () { return array('marketing' => lang('Marketing'), 'news' => lang('News')) + pg_legal_document_types() + array('kvkk' => lang('Personal Data Notice')); },
        'consent_status'      => function () { return array('granted' => lang('Granted'), 'refused' => lang('Refused')); },
        'consent_source'      => function () {
            return array('signup' => lang('Sign-up'), 'signup_link' => lang('The link in the sign-up mail'), 'checkout' => lang('The order page'), 'account' => lang('My Account'),
                'account_unproven' => lang('My Account, address not confirmed'), 'unsubscribe' => lang('Unsubscribe link'), 'panel' => lang('Panel'), 'api' => lang('API'), 'iys' => 'İYS', 'form' => lang('Form'),
                'complaint' => lang('Spam complaint'), 'message' => lang('The customer\'s message'), 'notify' => lang('Notification request'));
        },
        'bounce_source'       => function () { return array('dsn' => lang('The bounce mail'), 'manual' => lang('Added by hand')) + array_map(function ($transport) { return $transport['label']; }, pg_mail_transports()); },
        'bounce_kind'         => function () use ($each) { return $each(array('hard', 'soft', 'manual'), 'pg_mail_bounce_kind_label'); },
        'campaign_channel'    => function () { return array('email' => lang('E-mail'), 'sms' => lang('SMS')); },
        'campaign_type'       => function () { return array('manual' => lang('Manual'), 'automatic' => lang('Automatic')); },
        'user_role'           => function () { return array('administrator' => lang('Administrator'), 'designer' => lang('Designer'), 'manager' => lang('Manager'), 'user' => lang('User')); },
        'mail_transport'      => 'ws_mail_transport_labels',
        'whatsapp_type'       => function () {
            return array('text' => lang('Text'), 'image' => lang('A picture'), 'video' => lang('A video'), 'audio' => lang('A voice message'), 'document' => lang('A document'),
                'sticker' => lang('A sticker'), 'location' => lang('A location'), 'contacts' => lang('A contact card'), 'reaction' => lang('A reaction'), 'button' => lang('Button'));
        },

        // The rest.
        'form_source'         => 'ws_flow_form_sources',
        'application_decision' => 'ws_flow_application_decisions',
        'shift_how'           => function () { return array('sign_up' => lang('Signed up'), 'waitlist' => lang('Moved up from the waitlist'), 'swap' => lang('Took an offered place')); },
        'booking_status'      => function () use ($each) { return $each(array('requested', 'confirmed', 'cancelled', 'no_show', 'done'), 'pg_booking_customer_status_label'); },
        'queue_state'         => function () { return array('waiting' => lang('Waiting'), 'called' => lang('Called'), 'served' => lang('Done'), 'no_show' => lang('No-show')); },
        'survey_kind'         => function () { return array('nps' => 'NPS', 'csat' => 'CSAT', 'effort' => lang('Effort')); },
        'survey_touchpoint'   => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_surveys.php');

            return array_map(function ($point) { return lang($point['label']); }, pg_feedback_touchpoints());
        },
        'survey_band'         => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');

            return array_map(function ($band) { return lang($band[1]); }, pg_feedback_band_names());
        },
        'survey_record'       => function () {
            return array('booking' => lang('Booking'), 'ticket' => lang('Ticket'), 'course' => lang('Course'), 'form' => lang('Form'), 'order' => lang('Order'), 'conversation' => lang('Conversation'),
                'periodic' => lang('Every few months'));
        },
        'review_kind'         => function () { return array('page' => lang('Page'), 'record' => lang('Record')); },
        'task_status'         => 'ws_task_statuses',
        'task_priority'       => 'ws_task_priorities',
    );
}

/**
 * The fields of a record that hold a stored code, and the list of its codes
 * (ws_flow_record_get_fields()): the box that reads a record gives them by
 * name too, the one that finds records offers them. Pure.
 *
 * @param string $kind
 * @return array field => a key of ws_flow_code_lists()
 */
function ws_flow_code_record_fields($kind)
{
    $fields = array(
        'order'       => array('status' => 'order_any_status', 'follows_kind' => 'follow_kind'),
        'booking'     => array('status' => 'booking_status'),
        'task'        => array('status' => 'task_status', 'priority' => 'task_priority'),
        'cart_quote'  => array('status' => 'cart_quote_status'),
        'erp_invoice' => array('direction' => 'invoice_direction', 'document' => 'invoice_type', 'status' => 'invoice_status'),
    );

    return $fields[(string) $kind] ?? array();
}

/**
 * The names of a list's codes, none for a list nobody wrote. Pure but for
 * lang().
 *
 * @param string $list a key of ws_flow_code_lists()
 * @return array code => name
 */
function ws_flow_code_names($list)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_record_get.php');
    $lists = ws_flow_code_lists();

    return isset($lists[(string) $list]) ? array_map('strval', (array) call_user_func($lists[(string) $list])) : array();
}
