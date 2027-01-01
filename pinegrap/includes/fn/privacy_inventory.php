<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The personal data inventory: a catalogue in code of each table that holds
 * personal data (its categories, whose data it is, why it is kept, the
 * suggested legal ground and how long it is kept), the live counts of
 * records and people each line covers, and the transfers: each outside
 * service of the registry that is switched on, with its country and the data
 * it receives.
 *
 * The catalogue sits beside pg_privacy_erase_tables(): every table the
 * erasure reaches has a line here, and every registry row names its country
 * and data (tests/privacy_inventory_test.php fails otherwise). Purposes and
 * labels are English source text, translated where a screen draws them.
 * Legal grounds and retentions are suggested defaults, not legal advice.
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
 * The categories of personal data, in the order a list reads them. Labels
 * are English source text. Pure.
 *
 * @return array key => label
 */
function pg_privacy_inventory_categories()
{
    return array(
        'identity'      => 'Identity',
        'contact'       => 'Contact',
        'address'       => 'Address',
        'order_payment' => 'Order and payment',
        'ip_cookie'     => 'IP address and cookies',
        'location'      => 'Location',
        'signature'     => 'Signature',
        'uploads'       => 'Uploaded files',
        'messages'      => 'Messages and notes',
        'security'      => 'Sign-in security',
    );
}

/**
 * Whose data a line holds. Pure.
 *
 * @return array key => label
 */
function pg_privacy_inventory_subjects()
{
    return array(
        'customer'  => 'Customers',
        'visitor'   => 'Visitors',
        'applicant' => 'Applicants',
        'volunteer' => 'Volunteers',
        'staff'     => 'Staff',
    );
}

/**
 * The suggested legal grounds (KVKK article 5, GDPR article 6). Pure.
 *
 * @return array key => label
 */
function pg_privacy_inventory_grounds()
{
    return array(
        'consent'             => 'Explicit consent',
        'contract'            => 'Performance of a contract',
        'legal_obligation'    => 'Legal obligation',
        'legitimate_interest' => 'Legitimate interest',
        'establish_right'     => 'Establishing or defending a right',
    );
}

/**
 * How long a line's data is kept: until a person is erased, the log
 * retention of the Audit Trail card, a log's own period, or a retention
 * rule of the Privacy centre by its kind. Pure.
 *
 * @return array key => label
 */
function pg_privacy_inventory_retentions()
{
    return array(
        // The periods of the logs holding IP addresses, by the setting
        // that sets each.
        'visitor_records'  => 'How long we keep data: visitor records',
        'visitor_ips'      => 'How long we keep data: IP addresses',
        'firewall_log'     => 'Firewall and HTTPS: the firewall log\'s period',
        'api_log'          => 'Integrations: the API log\'s period',
        'until_erased'     => 'Until erased',
        'log_retention'    => 'The audit trail\'s retention',
        'site_log'         => 'The site log\'s period: 6 months',
        'consent_history'  => 'Consent history: 3 years, the answer in force always',
        'passive_contact'  => 'Rule: passive contacts',
        'form_submissions' => 'Rule: form submissions',
        'incomplete_carts' => 'Rule: incomplete carts',
        'orders'           => 'Rule: orders',
        'site_chats'       => 'Rule: site chats',
        'customer_conversations' => 'Rule: customer conversations',
        'closed_requests'  => 'Rule: closed requests',
        'left_volunteers'  => 'Rule: volunteers who left',
        'amazon_orders'    => 'Rule: Amazon orders',
        'tiktok_shop_orders' => 'Rule: TikTok Shop orders',
        'whatsapp_inbox'   => 'WhatsApp messages received: 2 years',
        'queue_keep'       => 'The queue place\'s keep period',
        'ad_conversions'   => 'Ad conversion events: 30 days',
        'import_keys'      => 'Keys of imported contacts: 30 days after the import; of imported authors: as long as their account stands',
        'import_files'     => 'Uploaded import files: 30 days after the import, 7 days for one not started',
        'waiting_imports'  => 'Files between two steps of an import: 1 day; marks of erased addresses go with their import',
        'record_imports'   => 'Import files: 7 days after the import, 1 day for a preview',
        'guest_sessions'   => 'Sessions of Workspace guests: 30 days after they end',
        'list_imports'     => 'Cut-off imports: 7 days after the last row',
        'link_request'     => 'Requests that wait for a link: 24 hours',
        'lead_journey'     => 'The journey\'s keep period (13 months)',
    );
}

/**
 * The retention key of each rule of the Privacy centre
 * (pg_privacy_rules_catalogue()): a table a rule deletes or anonymises
 * names that key among its retentions. Pure.
 *
 * @return array rule key => retention key
 */
function pg_privacy_inventory_rule_retentions()
{
    return array(
        'contacts'           => 'passive_contact',
        'forms'              => 'form_submissions',
        'carts'              => 'incomplete_carts',
        'orders'             => 'orders',
        'chats'              => 'site_chats',
        'conversations'      => 'customer_conversations',
        'requests'           => 'closed_requests',
        'volunteers'         => 'left_volunteers',
        'amazon_orders'      => 'amazon_orders',
        'tiktok_shop_orders' => 'tiktok_shop_orders',
    );
}

/**
 * The catalogue: table => line. Pure.
 *
 * categories: keys of pg_privacy_inventory_categories().
 * subjects:   keys of pg_privacy_inventory_subjects().
 * files:      optional: the data stands in files, not in a table; the
 *             function that counts them.
 * purpose:    why it is kept (English, a few words).
 * ground:     a key of pg_privacy_inventory_grounds().
 * retention:  a key of pg_privacy_inventory_retentions(), or a list of them.
 * person:     optional: the column naming the person, and its kind (int or
 *             text), for the count of people; a column the erasure finds or
 *             replaces in that table. Without it only records are counted.
 *             An int column also counts only the rows linked to somebody.
 * note:       optional: a sentence said after the purpose (English).
 *
 * @return array table => line
 */
function pg_privacy_inventory()
{
    $user = array('user_id', 'int');
    $contact = array('contact_id', 'int');
    $account = array('account_id', 'int');
    $sign_in = array(
        'categories' => array('security'),
        'subjects'   => array('customer', 'staff'),
        'ground'     => 'contract',
        'retention'  => 'until_erased',
        'person'     => $user,
    );

    return array(
        // Accounts and contacts.
        'user' => array('categories' => array('identity', 'contact', 'security'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Accounts that sign in to the site or the panel', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $user),
        'contacts' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Customers, subscribers and people who wrote in', 'ground' => 'legitimate_interest', 'retention' => 'passive_contact', 'person' => array('id', 'int')),
        'contacts_contact_groups_xref' => array('categories' => array('contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Contact group memberships', 'ground' => 'legitimate_interest', 'retention' => 'passive_contact', 'person' => $contact),
        'opt_in' => array('categories' => array('contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Mailing list subscriptions', 'ground' => 'consent', 'retention' => 'passive_contact', 'person' => $contact),
        'contact_tax_exemptions' => array('categories' => array('identity', 'order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Tax exemption certificates', 'ground' => 'legal_obligation', 'retention' => 'passive_contact', 'person' => $contact),
        'address_book' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer'),
            'purpose' => 'Saved addresses of an account', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('user', 'int')),
        'user_passkeys' => $sign_in + array('purpose' => 'Passkeys'),
        'user_identities' => array('categories' => array('identity', 'contact', 'security')) + $sign_in + array('purpose' => 'Sign-in with an outside account'),
        'user_mfa' => $sign_in + array('purpose' => 'Two-step verification'),
        'user_mfa_recovery' => $sign_in + array('purpose' => 'Two-step verification recovery codes'),
        'auth_tokens' => $sign_in + array('purpose' => 'Remembered sign-ins and API devices'),
        'push_subscriptions' => array('categories' => array('ip_cookie'), 'subjects' => array('staff'),
            'purpose' => 'Panel notifications in a browser', 'ground' => 'consent', 'retention' => 'until_erased', 'person' => $user),
        'site_push_subscription' => array('categories' => array('ip_cookie'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Site notifications in a browser', 'ground' => 'consent', 'retention' => 'until_erased', 'person' => $user),

        // Orders and money.
        'orders' => array('categories' => array('identity', 'contact', 'address', 'order_payment', 'ip_cookie'), 'subjects' => array('customer'),
            'purpose' => 'Orders, carts, their payment and delivery', 'ground' => 'contract', 'retention' => array('orders', 'incomplete_carts', 'amazon_orders', 'tiktok_shop_orders'), 'person' => array('billing_email_address', 'text')),
        'ship_tos' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer'),
            'purpose' => 'Delivery addresses of orders', 'ground' => 'contract', 'retention' => array('orders', 'incomplete_carts', 'amazon_orders', 'tiktok_shop_orders')),
        'order_items' => array('categories' => array('contact'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Watchers named on order lines', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('add_watcher', 'text'),
            'where' => "`add_watcher` <> ''"),
        // No retention rule reaches the accepted documents
        // (pg_privacy_rules_never_entries()).
        'order_documents' => array('categories' => array('ip_cookie'), 'subjects' => array('customer'),
            'purpose' => 'Proof that an order\'s legal documents were accepted', 'ground' => 'legal_obligation', 'retention' => 'until_erased'),
        'order_returns' => array('categories' => array('identity', 'order_payment', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Returns and their notes', 'ground' => 'contract', 'retention' => array('orders', 'amazon_orders', 'tiktok_shop_orders')),
        // The buyer's order, and until the refund is settled the shop's
        // sentence to them.
        'order_refund_attempts' => array('categories' => array('order_payment', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Refunds asked of the payment services', 'ground' => 'contract', 'retention' => array('orders', 'amazon_orders', 'tiktok_shop_orders')),
        'shipment_labels' => array('categories' => array('identity', 'address'), 'subjects' => array('customer'),
            'purpose' => 'Shipping labels', 'ground' => 'contract', 'retention' => array('orders', 'amazon_orders', 'tiktok_shop_orders')),
        'order_item_proofs' => array('categories' => array('identity', 'messages', 'uploads'), 'subjects' => array('customer'),
            'purpose' => 'Proofs of order lines and the buyers\' answers', 'ground' => 'contract', 'retention' => array('orders', 'amazon_orders', 'tiktok_shop_orders')),
        'order_withdrawals' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Statements of withdrawal from an order', 'ground' => 'legal_obligation', 'retention' => 'orders', 'person' => array('email', 'text')),
        // Swept after PG_AD_CONVERSION_KEEP_DAYS (ad_conversions.php), not
        // by the orders rule.
        'ad_conversion_events' => array('categories' => array('contact', 'ip_cookie'), 'subjects' => array('customer'),
            'purpose' => 'Order conversions sent to the ad services', 'ground' => 'consent', 'retention' => 'ad_conversions'),
        'gift_cards' => array('categories' => array('identity', 'contact', 'order_payment', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Gift cards and store credit', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('recipient_email_address', 'text')),
        'order_item_gift_cards' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Gift card details on order lines', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('recipient_email_address', 'text')),
        'subscription_events' => array('categories' => array('order_payment'), 'subjects' => array('customer'),
            'purpose' => 'What happened to a subscription, with the checks of a VAT id', 'ground' => 'contract', 'retention' => 'until_erased'),
        'order_refunds' => array('categories' => array('messages'), 'subjects' => array('customer'),
            'purpose' => 'Refunds and their notes', 'ground' => 'contract', 'retention' => 'until_erased'),
        'subscriptions' => array('categories' => array('order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Subscriptions charged from a stored card', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $user),
        'customer_rhythm' => array('categories' => array('order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Each customer\'s own order rhythm and stage', 'ground' => 'legitimate_interest', 'retention' => 'orders', 'person' => $contact),
        'cart_quotes' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Quotes made from a cart', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $contact),
        'wishlist_items' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Favourites', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $user),
        'stock_notify' => array('categories' => array('contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Back-in-stock notices', 'ground' => 'consent', 'retention' => 'until_erased', 'person' => array('email_address', 'text')),
        'bookings' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Bookings', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('email', 'text')),
        'feedback_responses' => array('categories' => array('contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Satisfaction survey answers', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $contact),
        'waiting_tickets' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Walk-in queue numbers and who took them', 'ground' => 'legitimate_interest', 'retention' => 'queue_keep', 'person' => $contact),
        'course_progress' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Members\' course progress', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $user),
        // The visitor journey (lead_journey_store.php), only with the cookie
        // notice's marketing yes; trimmed after the keep period.
        'lead_visits' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor', 'customer'),
            'purpose' => 'Visits of a browser that allowed marketing cookies, tied to its contact', 'ground' => 'consent', 'retention' => 'lead_journey', 'person' => $contact),
        'contact_journey' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor', 'customer'),
            'purpose' => 'A contact\'s journey: newsletter, campaign e-mails, downloads', 'ground' => 'consent', 'retention' => 'lead_journey', 'person' => $contact),
        'contact_scores' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor', 'customer'),
            'purpose' => 'A contact\'s interest score from their visits', 'ground' => 'consent', 'retention' => 'lead_journey', 'person' => $contact),
        'lead_browsers' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor', 'customer'),
            'purpose' => 'Browsers that allowed marketing cookies and the contact each is tied to', 'ground' => 'consent', 'retention' => 'lead_journey', 'person' => $contact),

        // Volunteering.
        'volunteers' => array('categories' => array('identity', 'contact'), 'subjects' => array('volunteer'),
            'purpose' => 'Volunteer profiles, skills and free hours', 'ground' => 'legitimate_interest', 'retention' => 'left_volunteers', 'person' => $contact),
        'volunteer_documents' => array('categories' => array('identity', 'uploads'), 'subjects' => array('volunteer'),
            'purpose' => 'Volunteers\' dated documents', 'ground' => 'legitimate_interest', 'retention' => 'left_volunteers', 'person' => array('volunteer_id', 'int')),
        'volunteer_signups' => array('categories' => array('identity', 'messages'), 'subjects' => array('volunteer'),
            'purpose' => 'Volunteers\' shifts, check-ins and hours', 'ground' => 'legitimate_interest', 'retention' => 'left_volunteers', 'person' => array('volunteer_id', 'int')),

        // Accounting.
        'erp_accounts' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer'),
            'purpose' => 'Customer accounts of the accounting', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => array('id', 'int')),
        'erp_audit_log' => array('categories' => array('identity', 'contact', 'ip_cookie', 'security'), 'subjects' => array('staff', 'customer'),
            'purpose' => 'The audit trail of the accounting', 'ground' => 'legal_obligation', 'retention' => 'until_erased'),
        'erp_invoices' => array('categories' => array('identity', 'contact', 'address', 'order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Invoices', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => $account),
        'erp_quotes' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Quotes', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $account),
        'erp_invoice_recurrences' => array('categories' => array('identity', 'order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Repeating invoices', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => $account),
        'erp_waybills' => array('categories' => array('identity', 'address'), 'subjects' => array('customer'),
            'purpose' => 'Waybills', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => $account),
        'erp_cash_transactions' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Receipts and payments', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => $account),
        'erp_account_transactions' => array('categories' => array('identity', 'order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Movements of customer accounts', 'ground' => 'legal_obligation', 'retention' => 'until_erased'),
        'erp_cheques' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Cheques and notes', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => $account),
        'erp_document_mails' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'E-mails sent with accounting documents', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => array('to_address', 'text')),
        'erp_reconciliation_log' => array('categories' => array('contact'), 'subjects' => array('customer'),
            'purpose' => 'Reconciliation letters sent, with the address', 'ground' => 'legal_obligation', 'retention' => 'until_erased', 'person' => array('sent_to', 'text')),

        // Forms and uploads.
        'forms' => array('categories' => array('identity', 'contact', 'ip_cookie'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Form submissions', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'form_data' => array('categories' => array('identity', 'contact', 'address', 'messages'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'What people typed into forms', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'form_signatures' => array('categories' => array('signature'), 'subjects' => array('customer', 'applicant'),
            'purpose' => 'Signatures on forms', 'ground' => 'contract', 'retention' => 'form_submissions'),
        'form_old_address' => array('categories' => array('identity'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Earlier addresses of records, sent on to the record', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'form_old_file' => array('categories' => array('identity'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Earlier file names of records, sent on to the file of today', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'seo_record' => array('categories' => array('identity'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'SEO scores and findings of records shown as pages', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'application_entries' => array('categories' => array('identity'), 'subjects' => array('applicant'),
            'purpose' => 'Applications and their decisions', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'membership_activations' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Requests to open an account for a membership', 'ground' => 'contract', 'retention' => 'until_erased'),
        'email_confirmations' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Sign-ups, new addresses and form records that wait for the link of their e-mail', 'ground' => 'contract', 'retention' => 'link_request'),
        'application_reviews' => array('categories' => array('messages'), 'subjects' => array('applicant', 'staff'),
            'purpose' => 'Reviewers\' scores and notes on applications', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        'application_reviewers' => array('categories' => array('identity', 'contact'), 'subjects' => array('staff'),
            'purpose' => 'Reviewers and jurors of application programmes', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('email', 'text')),
        'files' => array('categories' => array('uploads'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Files sent with forms', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions',
            'where' => '`id` IN (SELECT `file_id` FROM `form_data` WHERE `file_id` > 0)'),
        'record_revisions' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer', 'applicant'),
            'purpose' => 'Earlier copies of edited records', 'ground' => 'legitimate_interest', 'retention' => 'form_submissions'),
        // Files in data/record_imports, not a table: 'files' counts them.
        'record_imports' => array('categories' => array('identity', 'contact', 'address', 'messages'), 'subjects' => array('customer', 'visitor', 'applicant'),
            'purpose' => 'Files that undo an import of corrected form records; read by whoever may edit the form\'s records, and an erasure reaches them', 'ground' => 'legitimate_interest', 'retention' => array('record_imports', 'form_submissions'),
            'files' => 'pg_record_import_files_kept'),
        // Files in data/list_imports, not a table.
        'list_imports' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer', 'visitor', 'staff'),
            'purpose' => 'Rows of a contact, user, key code, submitted form or product import that was cut off, so that it can go on; offered to whoever started it, and an erasure reaches them', 'ground' => 'legitimate_interest', 'retention' => array('list_imports', 'until_erased'),
            'files' => 'pg_list_run_files_kept'),
        'watchers' => array('categories' => array('contact'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'People told of a record\'s changes', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('email_address', 'text')),

        // Comments.
        'comments' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Comments on the site\'s pages', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('created_user_id', 'int')),
        'comment_likes' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Members\' likes of comments', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'record_likes' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Members\' likes of records', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ap_followers' => array('categories' => array('identity'), 'subjects' => array('visitor'),
            'purpose' => 'Fediverse accounts that follow the site', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('actor_id', 'text')),
        'ap_reactions' => array('categories' => array('identity'), 'subjects' => array('visitor'),
            'purpose' => 'Likes and boosts from the Fediverse', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('actor_id', 'text')),
        'prototype_comments' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Comments on design prototypes', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'prototype_verdicts' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Approvals and change requests on design prototypes', 'ground' => 'contract', 'retention' => 'until_erased'),
        'prototype_links' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Approvers of design prototypes and their review mails', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('approver_email', 'text')),

        // Mail, messages and chats.
        'email_recipients' => array('categories' => array('contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Recipients of e-mail campaigns', 'ground' => 'consent', 'retention' => 'passive_contact', 'person' => array('email_address', 'text')),
        'mail_outbox' => array('categories' => array('contact', 'messages'), 'subjects' => array('customer', 'visitor', 'applicant', 'staff'),
            'purpose' => 'Mail waiting to be sent', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('recipient', 'text')),
        'notifications' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'The bell in the panel: orders, money, messages and mail told to the staff', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'mail_bounces' => array('categories' => array('contact'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Addresses whose mail bounced', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('address', 'text')),
        'sms_outbox' => array('categories' => array('contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Text messages', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('recipient', 'text')),
        'whatsapp_outbox' => array('categories' => array('contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'WhatsApp messages sent', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => array('recipient', 'text')),
        'whatsapp_inbox' => array('categories' => array('contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'WhatsApp messages received', 'ground' => 'legitimate_interest', 'retention' => 'whatsapp_inbox', 'person' => array('from_number', 'text')),
        'chat_conversations' => array('categories' => array('identity', 'contact', 'ip_cookie'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Site chats', 'ground' => 'legitimate_interest', 'retention' => 'site_chats'),
        'chat_messages' => array('categories' => array('messages', 'uploads'), 'subjects' => array('customer', 'visitor', 'staff'),
            'purpose' => 'Messages of site chats', 'ground' => 'legitimate_interest', 'retention' => 'site_chats'),

        // Workspace.
        'ws_mail_conversations' => array('categories' => array('identity', 'contact', 'messages', 'uploads'), 'subjects' => array('customer'),
            'purpose' => 'Customer conversations by e-mail, SMS and WhatsApp', 'ground' => 'legitimate_interest', 'retention' => 'customer_conversations'),
        'ws_approval_guests' => array('categories' => array('identity', 'contact', 'messages', 'ip_cookie'), 'subjects' => array('customer'),
            'purpose' => 'Guests who approve Workspace items', 'ground' => 'contract', 'retention' => 'until_erased', 'person' => array('email', 'text')),
        'ws_events' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Customer visits on the Work Calendar', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $contact),
        'ws_channels' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Channels of the Workspace, some about a customer', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $contact),
        'ws_messages' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Messages in the Workspace', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_guests' => array('categories' => array('identity'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Guests of Workspace channels', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_guest_sessions' => array('categories' => array('ip_cookie'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Browser sessions of Workspace guests', 'ground' => 'legitimate_interest', 'retention' => 'guest_sessions'),
        'ws_personal_plans' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Personal plans made for a customer', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $contact),
        'ws_assist_items' => array('categories' => array('identity', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Records assistants worked on in the Workspace', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_assist_jobs' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Records assistants worked on in the Workspace', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_ai_changes' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Changes proposed to a contact in the Workspace', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        // A run goes 30 days after it ended; one that waits stays as long.
        'ws_flow_runs' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Runs of automation flows about a person', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_scheduled_queue' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Queued starts of automation flows', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'ws_events_in' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer'),
            'purpose' => 'Events waiting for automation flows', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        // A row a flow added for a form submission goes with it, by its rule;
        // the other rows stay until erased.
        'ws_wtable_rows' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Rows of Data tables', 'ground' => 'legitimate_interest', 'retention' => array('form_submissions', 'until_erased')),
        'ws_wtable_row_bin' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Rows in a Data table\'s bin', 'ground' => 'legitimate_interest', 'retention' => array('form_submissions', 'until_erased')),
        'ws_wtable_site_people' => array('categories' => array('identity'), 'subjects' => array('customer'),
            'purpose' => 'Members named on a data table\'s site access', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ws_profiles' => array('categories' => array('identity', 'contact'), 'subjects' => array('staff'),
            'purpose' => 'Workspace profiles of the team', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ws_time_rates' => array('categories' => array('identity'), 'subjects' => array('staff'),
            'purpose' => 'Hourly rates of the team', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ws_standing_leaves' => array('categories' => array('identity'), 'subjects' => array('staff'),
            'purpose' => 'What an assistant may do without asking', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ws_notes' => array('categories' => array('messages', 'uploads'), 'subjects' => array('staff'),
            'purpose' => 'Notes in the Workspace', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        'ws_wtables' => array('categories' => array('messages'), 'subjects' => array('staff'),
            'purpose' => 'Data tables of the team', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user),
        // A channel's and the general memory are nobody's own.
        'ws_channel_memory' => array('categories' => array('messages'), 'subjects' => array('staff'),
            'purpose' => 'What people keep for the assistants that work for them', 'ground' => 'legitimate_interest', 'retention' => 'until_erased', 'person' => $user,
            'where' => '`user_id` > 0'),

        // Requests about personal data (includes/fn/privacy_requests.php).
        'privacy_requests' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Requests about personal data and their answers', 'ground' => 'legal_obligation', 'retention' => 'closed_requests', 'person' => array('email', 'text')),

        // Logs.
        // A fixed period, not the audit trail's (pg_privacy_retention_run()).
        'consent_log' => array('categories' => array('ip_cookie'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Proof of cookie and marketing consents', 'ground' => 'legal_obligation', 'retention' => 'consent_history', 'person' => array('person_token', 'text')),
        'log' => array('categories' => array('identity', 'contact', 'ip_cookie'), 'subjects' => array('staff', 'customer', 'visitor'),
            'purpose' => 'The site log of what was done', 'ground' => 'legitimate_interest', 'retention' => 'site_log'),
        // Links, not a table: the erasure counts them.
        'public_addresses' => array('categories' => array('identity', 'order_payment'), 'subjects' => array('customer'),
            'purpose' => 'Links that open an invoice, a quote, tickets or a proof without signing in', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'api_webhook_queue' => array('categories' => array('identity', 'contact', 'messages'), 'subjects' => array('customer', 'visitor'),
            'purpose' => 'Events waiting to be sent to connected applications', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'imports' => array('categories' => array('identity', 'contact'), 'subjects' => array('customer'),
            'purpose' => 'Reports of imports from another platform', 'ground' => 'legitimate_interest', 'retention' => 'until_erased'),
        'import_items' => array('categories' => array('contact'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Keys that let an import know a row again', 'ground' => 'legitimate_interest', 'retention' => 'import_keys',
            'where' => "`kind` IN ('contact', 'user')"),
        // Files in data/temp, not a table.
        'import_files' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Uploaded files of imports from another platform', 'ground' => 'legitimate_interest', 'retention' => array('import_files', 'until_erased'),
            'files' => 'pg_privacy_import_files_kept'),
        // Files in data/temp and the system's temporary folder, not a table.
        'waiting_imports' => array('categories' => array('identity', 'contact', 'address'), 'subjects' => array('customer', 'staff'),
            'purpose' => 'Files that wait between two steps of an import of accounts, of a workbook or into a Data table; after an erasure the import leaves out the rows of the person', 'ground' => 'legitimate_interest', 'retention' => array('waiting_imports', 'until_erased'),
            'files' => 'pg_import_waiting_files_kept'),
        'key_codes' => array('categories' => array('contact'), 'subjects' => array('customer'),
            'purpose' => 'Notes of key codes, with the number a code was sent to', 'ground' => 'legitimate_interest', 'retention' => 'until_erased',
            'where' => "`notes` <> ''"),
        'audit_log' => array('categories' => array('identity', 'ip_cookie', 'security'), 'subjects' => array('staff', 'customer'),
            'purpose' => 'The audit trail of changes', 'ground' => 'legal_obligation', 'retention' => 'log_retention',
            'note' => 'When records of a shared e-mail address or phone number stay behind, after an erasure or after a contact that had it is deleted, merged or changed, the audit trail keeps a mark made from it, not the address or number itself, so that later requests ask again whose they are.'),

        // Visitor records and request logs: an IP address with no person
        // the erasure finds, removed by their own periods.
        'visitors' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor'),
            'purpose' => 'Visits of the site\'s pages, for the visitor reports', 'ground' => 'legitimate_interest', 'retention' => array('visitor_records', 'visitor_ips')),
        'waf_log' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor'),
            'purpose' => 'Requests the firewall stopped or noted', 'ground' => 'legitimate_interest', 'retention' => 'firewall_log'),
        'api_request_log' => array('categories' => array('ip_cookie'), 'subjects' => array('visitor'),
            'purpose' => 'Requests to the site\'s API', 'ground' => 'legitimate_interest', 'retention' => 'api_log'),
    );
}

/**
 * What is wrong with one line, as the names of the keys at fault; an empty
 * list for a whole line. Pure.
 *
 * @param mixed $line
 * @return array list of key names
 */
function pg_privacy_inventory_line_problems($line)
{
    if (!is_array($line)) {
        return array('line');
    }

    $problems = array();
    $keys_of = function ($key, $allowed) use ($line) {
        if (!isset($line[$key])) {
            return false;
        }

        $keys = (array) $line[$key];

        if (!$keys) {
            return false;
        }

        foreach ($keys as $value) {
            if (!is_string($value) || !isset($allowed[$value])) {
                return false;
            }
        }

        return true;
    };

    if (!$keys_of('categories', pg_privacy_inventory_categories())) {
        $problems[] = 'categories';
    }

    if (!$keys_of('subjects', pg_privacy_inventory_subjects())) {
        $problems[] = 'subjects';
    }

    if (!isset($line['purpose']) || !is_string($line['purpose']) || (trim($line['purpose']) === '')) {
        $problems[] = 'purpose';
    }

    if (!isset($line['ground']) || !is_string($line['ground']) || !isset(pg_privacy_inventory_grounds()[$line['ground']])) {
        $problems[] = 'ground';
    }

    if (!$keys_of('retention', pg_privacy_inventory_retentions())) {
        $problems[] = 'retention';
    }

    if (isset($line['person'])) {
        $person = $line['person'];

        if (!is_array($person) || (count($person) !== 2) || !preg_match('/^[a-z_]+$/', (string) $person[0]) || !in_array($person[1], array('int', 'text'), true)) {
            $problems[] = 'person';
        }
    }

    return $problems;
}

/**
 * The query counting one line's records and, with a person column, the
 * people they name. Pure: table and columns come from the catalogue, never
 * from input.
 *
 * @param string $table
 * @param array  $line
 * @return string
 */
function pg_privacy_inventory_count_sql($table, array $line)
{
    $where = array();

    if (!empty($line['where'])) {
        $where[] = $line['where'];
    }

    $select = 'COUNT(*) AS records';

    if (!empty($line['person'])) {
        $column = '`' . $line['person'][0] . '`';

        if ($line['person'][1] === 'int') {
            $select .= ', COUNT(DISTINCT NULLIF(' . $column . ', 0)) AS people';
            $where[] = $column . ' > 0';
        } else {
            $select .= ', COUNT(DISTINCT NULLIF(' . $column . ", '')) AS people";
        }
    }

    return 'SELECT ' . $select . ' FROM `' . $table . '`' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
}

/**
 * The live counts of every line: records, and people where the line names a
 * person column. A table or column this site does not have, or a query that
 * fails, counts as null (not known), never as nothing.
 *
 * @return array table => array('records' => int|null, 'people' => int|null)
 */
function pg_privacy_inventory_counts()
{
    $counts = array();

    foreach (pg_privacy_inventory() as $table => $line) {
        $counts[$table] = array('records' => null, 'people' => null);

        if (isset($line['files'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_erase.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');
            $counts[$table]['records'] = (int) $line['files']();
            continue;
        }

        if (!pg_schema_has($table) || (!empty($line['person']) && !pg_schema_has($table, $line['person'][0]))) {
            continue;
        }

        $result = db_q(pg_privacy_inventory_count_sql($table, $line));
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if (!$row) {
            continue;
        }

        $counts[$table]['records'] = (int) $row['records'];

        if (isset($row['people'])) {
            $counts[$table]['people'] = (int) $row['people'];
        }
    }

    return $counts;
}

/**
 * The transfers: the registry's rows that are switched on, with the country
 * each sits in, the data it receives and why. Pure.
 *
 * A row is kept when its state is connected, needs attention, or cannot be
 * told (none: such a service may be in use). A row receives personal data
 * unless its data is 'none'; it is a transfer abroad when it does and its
 * country is not the site's ('*', many countries, counts as abroad).
 *
 * @param array  $registry     id => row (pg_connections_registry())
 * @param array  $states       id => state (pg_connections_screen_state())
 * @param string $site_country the site's two-letter country code
 * @return array id => name, group, uses, country, data, personal, abroad, unknown, note
 */
function pg_privacy_transfers(array $registry, array $states, $site_country)
{
    $list = array();

    foreach ($registry as $id => $row) {
        $state = isset($states[$id]) ? $states[$id] : 'none';

        if (!in_array($state, array('connected', 'attention', 'none'), true)) {
            continue;
        }

        $data = isset($row['data']) ? (array) $row['data'] : array();
        $country = isset($row['country']) ? (string) $row['country'] : '';
        $personal = ($data !== array()) && ($data !== array('none'));

        $list[$id] = array(
            'name'     => $row['name'],
            'group'    => $row['group'],
            'uses'     => $row['uses'],
            'country'  => $country,
            'data'     => $personal ? $data : array(),
            'personal' => $personal,
            'abroad'   => $personal && ($country !== strtoupper((string) $site_country)),
            'unknown'  => ($state === 'none'),
            'note'     => isset($row['note']) ? (string) $row['note'] : '',
        );
    }

    return $list;
}

/**
 * The transfers as this site stands, read from what the Connections screen
 * reads (no outside service is called).
 *
 * @param string $site_country the site's two-letter country code
 * @return array see pg_privacy_transfers()
 */
function pg_privacy_transfers_live($site_country)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    $facts = pg_connections_screen_facts();
    $registry = pg_connections_registry();
    $states = array();

    foreach ($registry as $id => $row) {
        $states[$id] = pg_connections_screen_state($row, $facts);
    }

    // The Google tag sends the visitor's address and cookies to Google while
    // it is on, whether or not a Google account is connected for the
    // figures (the registry's state reads the account only).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

    if (isset($registry['google_analytics']) && defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS
        && defined('GOOGLE_ANALYTICS_WEB_PROPERTY_ID') && (pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID) !== '')) {
        $states['google_analytics'] = 'connected';
    }

    // Google Analytics also measures the visitors who refuse cookies, without
    // cookies, while its switch acts (pg_ga_cookieless_active()).
    if (isset($registry['google_analytics']) && pg_ga_cookieless_active()) {
        $registry['google_analytics']['note'] = 'Also measures the visitors who refuse cookies, without cookies';
    }

    $transfers = pg_privacy_transfers($registry, $states, $site_country);

    // The problem report goes to Kodpen while it is on. It carries no
    // personal data, yet is listed so the records say what is sent, how
    // long it is kept and that no IP address is stored.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

    $problem_report = pg_problem_report_transfer(pg_problem_report_mode());

    if ($problem_report !== null) {
        $transfers['problem_report'] = $problem_report;
    }

    // Send feedback goes to Kodpen only when a panel user presses Send:
    // listed wherever the account menu offers it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');

    if (pg_vendor_feedback_shown(defined('PRIVATE_LABEL') && PRIVATE_LABEL, pg_demo())) {
        $transfers['vendor_feedback'] = pg_vendor_feedback_transfer($site_country);
    }

    // The free photo searches of the assistants and of "Describe it".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

    $transfers['photo_route'] = pg_photo_route_transfer();

    // The 3D drawings, while the site offers them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

    if (pg_drawing_3d_offered()) {
        $transfers['drawing_3d'] = pg_drawing_3d_transfer();
    }

    return $transfers;
}
